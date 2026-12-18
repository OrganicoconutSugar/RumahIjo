import assert from 'node:assert/strict';
import test from 'node:test';
import { maxChatMessages, restoreLiveConversation } from './chatDemoState.js';

test('live conversation restores valid user and assistant turns and filters invalid entries', () => {
  const raw = JSON.stringify([
    { role: 'user', text: ' Ada kamar kosong? ', createdAt: 1730000000000 },
    {
      role: 'assistant',
      text: 'Kamar 109 kosong.',
      createdAt: 1730000001000,
      actions: [{ label: 'Hubungi via WhatsApp', href: 'https://wa.me/6285117473635', external: true }, null],
    },
    { role: 'system', text: 'Should be ignored', createdAt: 1730000002000 },
    { role: 'user', text: '   ', createdAt: 1730000003000 },
    { role: 'user', text: 'No timestamp' },
    { role: 'user', text: 'Invalid date', createdAt: -1 },
    null,
  ]);

  assert.deepEqual(restoreLiveConversation(raw), [
    { role: 'user', text: 'Ada kamar kosong?', createdAt: 1730000000000, actions: [] },
    {
      role: 'assistant',
      text: 'Kamar 109 kosong.',
      createdAt: 1730000001000,
      actions: [{ label: 'Hubungi via WhatsApp', href: 'https://wa.me/6285117473635', external: true }],
    },
  ]);

  for (const invalid of [null, '{}', 'broken json']) {
    assert.deepEqual(restoreLiveConversation(invalid), []);
  }
});

test('live conversation retains only the latest fifty messages in original order', () => {
  const messages = Array.from({ length: maxChatMessages + 5 }, (_, index) => ({
    role: index % 2 === 0 ? 'user' : 'assistant',
    text: `Pesan ${index}`,
    createdAt: index + 1,
    actions: [],
  }));
  assert.deepEqual(restoreLiveConversation(JSON.stringify(messages)), messages.slice(5));
});
