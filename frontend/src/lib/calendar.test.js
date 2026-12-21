// Run with: npm test
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { googleCalendarUrl } from './calendar.js'

const params = (event) => Object.fromEntries(new URL(googleCalendarUrl(event)).searchParams)
const base = { name: 'Research Forum', event_date: '2027-02-10', end_date: null, event_time: '08:00:00', end_time: '17:00:00', location: 'University Hall', department: 'CAS' }

test('one day with times', () => {
  const p = params(base)
  assert.equal(p.action, 'TEMPLATE')
  assert.equal(p.text, 'Research Forum')
  assert.equal(p.dates, '20270210T080000/20270210T170000')
  assert.equal(p.ctz, 'Asia/Manila')
  assert.equal(p.location, 'University Hall, New Era University')
  assert.equal(p.recur, undefined)
  assert.match(p.details, /CAS/)
})

test('several days repeat the same hours each day', () => {
  const p = params({ ...base, end_date: '2027-02-12' })
  assert.equal(p.dates, '20270210T080000/20270210T170000')
  assert.equal(p.recur, 'RRULE:FREQ=DAILY;COUNT=3')
})

test('across the end of a month', () => {
  assert.equal(params({ ...base, event_date: '2027-01-30', end_date: '2027-02-02' }).recur, 'RRULE:FREQ=DAILY;COUNT=4')
})

test('no time yet: all day, the last day included', () => {
  assert.equal(params({ ...base, event_time: null, end_time: null }).dates, '20270210/20270211')
  assert.equal(params({ ...base, event_time: null, end_time: null, end_date: '2027-02-12' }).dates, '20270210/20270213')
})

test('no end time: one hour, and the details say so', () => {
  const p = params({ ...base, end_time: null })
  assert.equal(p.dates, '20270210T080000/20270210T090000')
  assert.match(p.details, /End time to be announced/)
})

test('a night that ends after midnight', () => {
  assert.equal(params({ ...base, event_time: '20:00', end_time: '01:00' }).dates, '20270210T200000/20270211T010000')
})

test('no venue yet', () => {
  assert.equal(params({ ...base, location: null }).location, 'New Era University')
})
