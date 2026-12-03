-- Removes only saved Madar chat history and action review metadata.
-- It does not touch company knowledge/RAG sources or Archive data.
DROP TABLE IF EXISTS assistant_messages;
DROP TABLE IF EXISTS assistant_conversations;
