export const chatSessionKey = 'rumahijo-visitor-chat-demo-v1';
export const maxChatLength = 1000;
export const maxChatMessages = 50;

export function restoreChatMessages(value) {
  try {
    const messages = JSON.parse(value);
    if (!Array.isArray(messages)) return [];

    return messages.filter(message => (
      message && typeof message.text === 'string' && message.text.trim().length > 0
      && message.text.length <= maxChatLength
      && Number.isFinite(message.createdAt) && message.createdAt > 0 && message.createdAt <= 8640000000000000
    )).slice(-maxChatMessages).map(message => ({
      text: message.text.trim(), createdAt: message.createdAt,
    }));
  } catch {
    return [];
  }
}
