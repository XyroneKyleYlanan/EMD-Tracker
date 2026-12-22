import assert from 'node:assert/strict'
import { test } from 'node:test'
import { busiest, duration, percent } from './analytics.js'

test('the busiest one, or nothing when there are no events', () => {
  assert.deepEqual(busiest([1, 5, 5], ['Mon', 'Tue', 'Wed']), { name: 'Tue', events: 5 })
  assert.equal(busiest([0, 0], ['Mon', 'Tue']), null)
})

test('how long an answer took, in the unit people would use', () => {
  assert.equal(duration(null), 'None yet')
  assert.equal(duration(0), '1 min')
  assert.equal(duration(59), '59 min')
  assert.equal(duration(60), '1 hour')
  assert.equal(duration(300), '5 hours')
  assert.equal(duration(3 * 24 * 60), '3 days')
})

test('a part of nothing is zero', () => {
  assert.equal(percent(1, 0), 0)
  assert.equal(percent(1, 3), 33)
})
