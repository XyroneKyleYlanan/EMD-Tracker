import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../lib/api'
import { useAuth } from '../contexts/auth'
import EventFormDialog from './EventFormDialog'
import { ChatIcon, CheckIcon, CloseIcon, SendIcon } from './icons'
import { answerBlocks, EXAMPLES, historyFrom } from '../lib/assistant'
import { slotLines } from '../lib/bookings'
import { useEscapeKey } from '../lib/useEscapeKey'

const iconButton = 'p-2 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-900 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green'

/**
 * The chat on every page. It lives beside the pages, so it stays open while
 * people move around, and it's gone after a reload or logging out.
 * onSaved: something was booked or added from here, so the page behind is old.
 */
export default function Assistant({ onSaved }) {
  const { user } = useAuth()
  const [open, setOpen] = useState(false)
  const [messages, setMessages] = useState([])
  const [text, setText] = useState('')
  const [waiting, setWaiting] = useState(false)
  const [error, setError] = useState(null)
  const [form, setForm] = useState(null)
  const inputRef = useRef(null)
  const buttonRef = useRef(null)
  const endRef = useRef(null)
  const panelRef = useRef(null)
  // Goes up with "New chat", so an answer to the old one is dropped.
  const chat = useRef(0)

  const close = () => setOpen(false)
  useEscapeKey(close, open)

  // Opening goes to the typing box, closing back to the button it came from.
  useEffect(() => {
    if (!open) return
    inputRef.current?.focus()
    const button = buttonRef.current
    return () => button?.focus()
  }, [open])

  useEffect(() => {
    endRef.current?.scrollIntoView({ block: 'nearest' })
  }, [messages, waiting, error, open])

  // An iPhone's keyboard covers the page and pushes it up, so on a phone the
  // chat follows the part of the screen that still shows.
  useEffect(() => {
    const screen = window.visualViewport
    if (!open || !screen) return
    function fit() {
      const phone = window.matchMedia('(max-width: 767px)').matches
      Object.assign(panelRef.current.style, phone ? { top: `${screen.offsetTop}px`, height: `${screen.height}px` } : { top: '', height: '' })
    }
    function resize() {
      fit()
      endRef.current?.scrollIntoView({ block: 'nearest' })
    }
    fit()
    screen.addEventListener('resize', resize)
    screen.addEventListener('scroll', fit)
    return () => {
      screen.removeEventListener('resize', resize)
      screen.removeEventListener('scroll', fit)
    }
  }, [open])

  async function answer(chatSoFar) {
    const current = chat.current
    setError(null)
    setWaiting(true)
    try {
      const { data } = await api.post('/assistant', { message: chatSoFar.at(-1).text, history: historyFrom(chatSoFar.slice(0, -1)) })
      if (current === chat.current) setMessages([...chatSoFar, { from: 'assistant', text: data.answer, card: data.card }])
    } catch (err) {
      if (current === chat.current) setError(err.response?.data?.message || 'Could not get an answer. Check your connection.')
    }
    if (current === chat.current) setWaiting(false)
  }

  function ask(question) {
    if (!question.trim() || waiting) return
    const next = [...messages, { from: 'person', text: question.trim() }]
    // A question that got no answer is replaced, not asked twice.
    const chatSoFar = error ? [...messages.slice(0, -1), next.at(-1)] : next
    setMessages(chatSoFar)
    setText('')
    answer(chatSoFar)
    inputRef.current?.focus()
  }

  function startOver() {
    chat.current += 1
    setMessages([])
    setError(null)
    setWaiting(false)
    setText('')
    inputRef.current?.focus()
  }

  function changeCard(index, changes) {
    setMessages((prev) => prev.map((message, i) => (i === index ? { ...message, ...changes } : message)))
  }

  // Only the newest card can be pressed, so a changed plan isn't sent twice.
  const newest = messages.findLastIndex((message) => message.card)

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        onClick={() => setOpen(true)}
        aria-label="Open the assistant"
        title="Assistant"
        className={`${open ? 'hidden' : 'flex'} fixed right-4 bottom-20 md:right-6 md:bottom-6 z-20 w-12 h-12 items-center justify-center rounded-full bg-neu-green hover:bg-neu-green-dark text-white shadow-lg transition focus:outline-none focus-visible:ring-2 focus-visible:ring-neu-green focus-visible:ring-offset-2`}
      >
        <ChatIcon width={22} height={22} />
      </button>

      {open && (
        <section
          ref={panelRef}
          role="dialog"
          aria-label="Assistant"
          className="fixed z-30 md:z-20 inset-0 h-dvh md:inset-auto md:right-6 md:bottom-6 md:w-96 md:h-[min(38rem,calc(100dvh-7rem))] flex flex-col bg-white md:border md:border-gray-200 md:rounded-xl md:shadow-xl overflow-hidden"
        >
          <div className="flex items-center gap-1 pl-4 pr-2 h-14 border-b border-gray-200 flex-shrink-0">
            <h2 className="flex-1 text-sm font-semibold text-gray-900">Assistant</h2>
            {messages.length > 0 && (
              <button type="button" onClick={startOver} className="text-xs font-medium text-gray-600 hover:bg-gray-100 px-2.5 py-2 rounded-lg transition">New chat</button>
            )}
            <button type="button" onClick={close} aria-label="Close" title="Close (Esc)" className={iconButton}>
              <CloseIcon width={18} height={18} />
            </button>
          </div>

          <div className="flex-1 overflow-y-auto overscroll-contain px-4 py-4 space-y-4" aria-live="polite">
            {messages.length === 0 && <Welcome examples={EXAMPLES[user.role]} onAsk={ask} />}
            {messages.map((message, i) => (message.from === 'person' ? (
              <div key={i} className="ml-10 flex justify-end">
                <p className="px-3 py-2 rounded-xl bg-gray-100 text-sm text-gray-900 whitespace-pre-wrap break-words min-w-0">{message.text}</p>
              </div>
            ) : (
              <div key={i} className="space-y-3">
                <Answer text={message.text} onLink={() => window.matchMedia('(max-width: 767px)').matches && setOpen(false)} />
                {message.card && (
                  <BookingCard
                    card={message.card}
                    done={message.done}
                    old={i !== newest}
                    onChange={(changes) => changeCard(i, changes)}
                    onOpenForm={() => setForm({ card: message.card, index: i })}
                    onSaved={onSaved}
                  />
                )}
              </div>
            )))}
            {waiting && <Waiting />}
            {error && (
              <div role="alert" className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-sm text-rose-800">
                {error}{' '}
                <button type="button" onClick={() => answer(messages)} className="font-medium underline">Try again</button>
              </div>
            )}
            {messages.length > 0 && <div ref={endRef} />}
          </div>

          <form
            onSubmit={(e) => { e.preventDefault(); ask(text) }}
            className="p-3 border-t border-gray-200 flex-shrink-0"
          >
            <div className="flex items-end gap-1 border border-gray-300 rounded-lg pr-1 focus-within:ring-2 focus-within:ring-neu-green focus-within:border-transparent">
              {/* 16 px on phones, or an iPhone zooms in. */}
              <textarea
                ref={inputRef}
                rows={1}
                maxLength={1000}
                value={text}
                onChange={(e) => setText(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                    e.preventDefault()
                    ask(text)
                  }
                }}
                aria-label="Your question"
                placeholder="Ask a question"
                className="flex-1 min-w-0 max-h-32 px-3 py-2.5 text-base md:text-sm bg-transparent resize-none field-sizing-content focus:outline-none"
              />
              <button type="submit" disabled={!text.trim() || waiting} aria-label="Send" title="Send" className="my-1 p-2 rounded-md text-neu-green hover:bg-gray-100 disabled:text-gray-300 disabled:hover:bg-transparent transition">
                <SendIcon width={18} height={18} />
              </button>
            </div>
          </form>
        </section>
      )}

      {form && (
        <EventFormDialog
          start={form.card}
          onClose={() => setForm(null)}
          onSaved={() => {
            changeCard(form.index, { done: 'Added to the Schedule.' })
            setForm(null)
            onSaved()
          }}
        />
      )}
    </>
  )
}

function Welcome({ examples, onAsk }) {
  return (
    <div>
      <p className="text-sm text-gray-900">Ask about events, free dates, or how to do something here.</p>
      <p className="mt-1 text-xs text-gray-500">An AI service writes the answers, so leave out passwords and personal details.</p>
      <div className="mt-4 space-y-2">
        {examples.map((example) => (
          <button
            key={example}
            type="button"
            onClick={() => onAsk(example)}
            className="block w-full text-left px-3 py-2.5 border border-gray-200 rounded-lg text-sm text-gray-700 hover:bg-gray-50 transition"
          >
            {example}
          </button>
        ))}
      </div>
    </div>
  )
}

function Answer({ text, onLink }) {
  const line = (parts) => parts.map((part, i) => {
    if (part.to) return <Link key={i} to={part.to} onClick={onLink} className="font-medium text-neu-green hover:underline">{part.text}</Link>
    return part.bold ? <strong key={i} className="font-semibold text-gray-900">{part.text}</strong> : part.text
  })

  return (
    <div className="space-y-2 text-sm text-gray-700 leading-relaxed break-words">
      {answerBlocks(text).map(({ type, lines }, i) => {
        if (type === 'text') return <p key={i}>{lines.map((parts, j) => <span key={j}>{j > 0 && <br />}{line(parts)}</span>)}</p>
        const List = type === 'numbers' ? 'ol' : 'ul'
        return (
          <List key={i} className={`pl-5 space-y-1 ${type === 'numbers' ? 'list-decimal' : 'list-disc'} marker:text-gray-400`}>
            {lines.map((parts, j) => <li key={j}>{line(parts)}</li>)}
          </List>
        )
      })}
    </div>
  )
}

// What was prepared. Nothing is saved until its button is pressed.
function BookingCard({ card, done, old, onChange, onOpenForm, onSaved }) {
  const [sending, setSending] = useState(false)
  const [error, setError] = useState(null)

  async function send() {
    setSending(true)
    setError(null)
    try {
      const { booking } = (await api.post('/bookings', card)).data
      onChange({ done: booking.status === 'waitlisted' ? 'You\'re on the waitlist.' : 'Sent. The EMD will answer your booking.' })
      onSaved()
    } catch (err) {
      const { message, errors, conflicts } = err.response?.data || {}
      // Someone was faster: the same card now offers the waitlist.
      if (conflicts) onChange({ card: { ...card, waitlist: true } })
      setError(conflicts ? 'Someone just booked this time.' : Object.values(errors || {})[0]?.[0] || message || 'Could not send it. Try again.')
      setSending(false)
    }
  }

  return (
    <div className={`border border-gray-200 rounded-lg p-3 ${old && !done ? 'opacity-50' : ''}`}>
      <div className="text-sm font-medium text-gray-900 break-words">{card.name}</div>
      {slotLines(card).map((line) => <div key={line} className="text-xs text-gray-600 mt-0.5 break-words">{line}</div>)}
      {error && <div role="alert" className="mt-2 text-xs text-rose-600">{error}</div>}
      {done ? (
        <p role="status" className="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-emerald-700">
          <CheckIcon width={15} height={15} /> {done}
        </p>
      ) : !old && (
        <>
          {card.waitlist && <p className="mt-2 text-xs text-gray-500">This time is taken. If it&apos;s freed, the first in line gets it.</p>}
          <button
            type="button"
            onClick={card.type === 'event' ? onOpenForm : send}
            disabled={sending}
            className="mt-3 w-full text-sm bg-neu-green hover:bg-neu-green-dark text-white px-4 py-2 rounded-lg font-medium transition disabled:opacity-60"
          >
            {card.type === 'event' ? 'Open the form' : sending ? 'Sending...' : card.waitlist ? 'Join the waitlist' : 'Send booking'}
          </button>
        </>
      )}
    </div>
  )
}

// The free AI service is sometimes slow, so after a while it says that it hasn't stopped.
function Waiting() {
  const [slow, setSlow] = useState(false)
  useEffect(() => {
    const timer = setTimeout(() => setSlow(true), 8000)
    return () => clearTimeout(timer)
  }, [])

  return (
    <p role="status" className="text-sm text-gray-500 animate-pulse">
      {slow ? 'Still looking. The AI service is busy, so this can take half a minute.' : 'Looking it up...'}
    </p>
  )
}
