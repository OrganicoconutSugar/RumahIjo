export const liveChatSessionKey = 'rumahijo-visitor-chat-v2';
export const maxChatLength = 1000;
export const maxChatMessages = 50;

export function restoreLiveConversation(value) {
  try {
    const messages = JSON.parse(value);
    if (!Array.isArray(messages)) return [];

    return messages
      .filter(message => (
        message
        && (message.role === 'user' || message.role === 'assistant')
        && typeof message.text === 'string'
        && message.text.trim().length > 0
        && message.text.length <= 4000
        && Number.isFinite(message.createdAt)
        && message.createdAt > 0
        && message.createdAt <= 8640000000000000
      ))
      .slice(-maxChatMessages)
      .map(message => ({
        role: message.role,
        text: message.text.trim(),
        createdAt: message.createdAt,
        actions: Array.isArray(message.actions)
          ? message.actions.filter(a => a && typeof a.label === 'string' && typeof a.href === 'string')
          : [],
      }));
  } catch {
    return [];
  }
}
