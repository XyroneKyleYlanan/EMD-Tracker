import assert from 'node:assert/strict'
import { test } from 'node:test'
import { placeText } from './bookings.js'

const slot = { event_date: '2026-12-23', end_date: null, event_time: '11:50:00', end_time: '13:00:00', location: 'Main Building lobby' }

test('a place in line says what holds the slot, and whether that is final', () => {
  assert.equal(
    placeText({ place: 1, behind: [{ ...slot, id: 'b7', name: 'Pencil booked by CED' }] }),
    '1st in line · Pencil booked by CED, Main Building lobby, 11:50 AM – 1:00 PM',
  )
  assert.equal(
    placeText({ place: 2, behind: [{ ...slot, id: 12, name: 'YES' }] }),
    '2nd in line · Approved: YES, Main Building lobby, 11:50 AM – 1:00 PM',
  )
  assert.equal(
    placeText({ place: 1, behind: [{ ...slot, id: 13, name: 'Exhibit', event_time: null, end_time: null }] }),
    '1st in line · Approved: Exhibit, Main Building lobby, all day',
  )
  assert.equal(placeText({ place: 1, behind: [] }), '1st in line')
})
