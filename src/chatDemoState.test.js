import assert from 'node:assert/strict';
import test from 'node:test';
import { maxChatLength, restoreChatMessages } from './chatDemoState.js';

test('chat recovers only valid local messages without imported sender or delivery claims', () => {
  const value = JSON.stringify([
    { text: ' Kamar 106 masih kosong? ', createdAt: 1730000000000, role: 'owner', delivered: true },
    { text: ' ', createdAt: 1 },
    { text: 'No timestamp' },
    { text: 'Too long'.repeat(maxChatLength), createdAt: 1 },
    { text: 'Invalid date', createdAt: -1 },
    { text: 'Date outside supported range', createdAt: 1e20 },
    null,
  ]);
  assert.deepEqual(restoreChatMessages(value), [{ text: 'Kamar 106 masih kosong?', createdAt: 1730000000000 }]);
  for (const invalid of [null, '{}', 'broken json']) assert.deepEqual(restoreChatMessages(invalid), []);
});

test('chat retains the latest fifty local messages in their original order', () => {
  const messages = Array.from({ length: 55 }, (_, index) => ({ text: `Pertanyaan ${index}`, createdAt: index + 1 }));
  assert.deepEqual(restoreChatMessages(JSON.stringify(messages)), messages.slice(5));
});
