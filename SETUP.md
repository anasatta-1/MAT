# Matt Carbon setup

Matt Carbon is a standalone PHP and MySQL app. It uses its own `matt_carbon_db` database and does not read or write MAT's database.

## WampServer install

1. Place this folder at `C:\wamp64\www\matt-carbon`.
2. Start Apache and MySQL in WampServer. PHP 8.1 or newer is recommended; document analysis uses the PHP fileinfo and ZipArchive extensions.
3. In phpMyAdmin, import `database.sql`. The SQL creates `matt_carbon_db` and seeds the Matt Carbon company, departments, and six PIN accounts. Import it into a fresh database; re-importing the seed after changing PINs does not reset those accounts.
4. The default local database configuration is MySQL on `127.0.0.1`, database `matt_carbon_db`, user `root`, and a blank password. Set `MAT_CARBON_DB_HOST`, `MAT_CARBON_DB_NAME`, `MAT_CARBON_DB_USER`, and `MAT_CARBON_DB_PASS` in the PHP/Apache environment when your local credentials differ.
5. Open `http://localhost/matt-carbon/`. Audio recording works on localhost; remote microphone use requires HTTPS.
6. Keep `uploads` writable by Apache. The folder blocks direct web requests; authenticated audio is streamed by `audio.php`. Ensure Apache allows the upload directory's `.htaccess` rules (`AllowOverride` for this directory).
7. Matt Carbon includes certs/cacert.pem for PHP cURL to verify Groq TLS certificates. If the bundle is missing, restore it or configure curl.cainfo in the active WAMP php.ini; certificate verification must remain enabled. Add a valid GROQ_API_KEY to the Apache environment or create includes/groq_config.php from includes/groq_config.example.php. AI transcription and suggestions remain unavailable until a valid key is configured; other app features work without it.
8. Schedule `cleanup_upload_chunks.php` once a day through Windows Task Scheduler using the Wamp PHP executable. For example, run `C:\wamp64\bin\php\php8.3.6\php.exe C:\wamp64\www\matt-carbon\cleanup_upload_chunks.php`. It deletes temporary chunk files older than 24 hours.

## Initial accounts

Sign-in uses only a PIN. PINs are stored as password hashes in the database. The initial accounts are Adnan, Anas, Software Engineer 1, Software Engineer 2, Accountant 1, and Sales 1. The six bootstrap PINs supplied for this install are preloaded; change them through Team settings after the first sign-in if they should no longer be used.

Adnan is the General Manager. Anas leads Software and supervises both software engineers. Accountant 1 and Sales 1 report to Adnan.

## Archive documents and AI suggestions

- Fresh installs get the document and non-audio AI suggestion tables from `database.sql`.
- Existing installations: select the Matt Carbon database in phpMyAdmin and import `archive_migration.sql` once. Import `chat_migration.sql` separately if chat tables are not already installed.
- Keep `uploads/documents` writable by PHP and retain its `.htaccess`; documents are streamed through an authenticated Archive route, not exposed as direct links.
- Actions accepts PDF, DOCX, ODT, TXT, and CSV files up to 20 MB. AI extracts readable text from these formats, then sends that text to the configured Groq chat-completion model. Scanned PDFs require OCR and cannot be analyzed by this extractor.
- Archive lets authorized employees request suggestions for recordings, notes, and documents. Audio still needs transcription before task suggestions. General Managers review document/note suggestions and can convert them to tickets.

## Madar company knowledge (optional RAG)

Madar's curated knowledge base is separate from the user-facing Archive. There is no document upload screen or client upload route. Developers index approved company documents from the server command line; source files are kept outside the public website folder, and only text chunks plus embeddings are stored in the database.

- Fresh installs create the knowledge tables from `database.sql`. Existing installs: import `rag_migration.sql` into `matt_carbon_db` once.
- Configure `OPENAI_API_KEY` for both PHP/Apache and the developer's PHP CLI environment. Indexing sends document text to OpenAI's embeddings API using `text-embedding-3-small` by default ([embedding API guide](https://developers.openai.com/api/docs/guides/embeddings)). Madar sends only the selected excerpts to the configured Groq chat model when a user asks with company knowledge enabled.
- Set `MAT_CARBON_KNOWLEDGE_DIR` to a private folder outside the website root, for example `C:\wamp64\private\matt-carbon-knowledge`. The indexer rejects a folder inside `C:\wamp64\www\matt-carbon`.
- RAG is disabled unless `MADAR_RAG_ENABLED=1`. When enabled and the embedding key is configured, Madar shows a **Search company knowledge** option. It is on by default per question and can be turned off. If the option is off, Madar follows its existing structured-data flow.
- Index a policy, reference guide, or roster CSV with the developer-only CLI. `--company` is the numeric ID from the `companies` table; titles are unique per company. Re-indexing the same title replaces its previous version.

```powershell
php tools/index_company_knowledge.php --company=1 --file="C:\secure-staging\Employee Handbook.pdf" --title="Employee Handbook" --visibility=company
```

- Use `--visibility=managers` for manager-only material. Company-wide sources are visible to signed-in users in that company. Retrieval filters company and visibility before passing text to Madar.
- Remove a source and its vectors with `php tools/index_company_knowledge.php --company=1 --delete-title="Employee Handbook"`.
- Supported source files are text-based PDF, DOCX, ODT, TXT, MD, and CSV, up to 20 MB. Scanned PDFs need OCR before indexing. No source is copied into `uploads` or made available through a web URL.
- The initial vector search scans that company's indexed chunks in MySQL, suitable for a curated company knowledge set. The source/chunk tables and retriever are separate from Archive tables so the retrieval backend can be replaced if the knowledge corpus grows substantially.

## Madar conversations and action review

- Fresh installs get private saved Madar conversation tables from `database.sql`. For an existing install, import `madar_conversations_migration.sql` once into `matt_carbon_db`.
- Conversation history is private to its owner and company. Users can reopen or delete their own conversations from Madar.
- Madar presents supported project, task, and message actions in an editable review card. It rechecks permissions and selected people/projects on confirmation. Database changes for a confirmed action batch and its conversation status commit together; a database error rolls the batch back.
- To remove this feature, import `madar_conversations_rollback.sql`. This drops saved Madar conversation content and review metadata only. It does not touch Archive data or the separate company knowledge/RAG tables. Back up the database first if you need to preserve conversation history.
- Calendar and email notifications are external services triggered after the database commit. A database rollback cannot retract a notification already accepted by Google.
- Madar also supports meeting-note summaries with reviewable follow-up tasks, clickable next-step suggestions, project briefings with ticket links, reusable prompt shortcuts, and links to completed actions.
- Existing installations: import `madar_reports_migration.sql` to enable manager weekly-report subscriptions. Managers can opt in from Madar; reports are delivered to Notifications and open as saved Madar conversations.
- Schedule `C:\wamp64\bin\php\php8.1.28\php.exe C:\wamp64\www\matt-carbon\tools\generate_madar_weekly_reports.php` to run daily in Windows Task Scheduler. The script creates a report only on its configured weekday (Monday by default) and only once per day. It uses Asia/Dubai by default; set `MAT_CARBON_TIMEZONE` if the report day should follow another timezone.
- To remove only weekly-report scheduling, import `madar_reports_rollback.sql`. Existing report conversations and notifications remain available.

## Chat setup

- Fresh installs get the private one-to-one chat tables from `database.sql`.
- For an existing installation, select the Matt Carbon database in phpMyAdmin and import `chat_migration.sql` once.
- Keep `uploads/chat` writable by PHP. Its `.htaccess` blocks direct web access; chat attachments are delivered only after a participant check in `chat.php`.
- Chat documents are limited to 20 MB and voice messages to 15 MB. Browser microphone recording requires HTTPS (or localhost).

## Google Calendar and Gmail notifications

- Existing databases: import `google_migration.sql` once. This stores each employee's Google account connection, opt-in settings, and Matt Carbon calendar-event IDs.
- Create a Google Cloud OAuth client for a web application, enable the Google Calendar API, and set its authorized redirect URI to the exact URL for `google_callback.php`. For production, use the public HTTPS site URL; localhost is suitable for development.
- Copy `includes/google_config.example.php` to `includes/google_config.php`, then enter the client ID and secret from Google Cloud. Keep the redirect URI exactly equal to the URI in Google Cloud. The optional token-encryption key may be left blank; Matt Carbon derives it from the Google client secret. `google_config.php` is excluded from Git.
- For email, configure authenticated SMTP values in `google_config.php`. A dedicated Gmail sender account can use `smtp.gmail.com`, port `587`, encryption `tls`, and a Google App Password. Do not use a normal Google password. Gmail delivery requires 2-Step Verification before Google allows an App Password. Emails go to the recipient employee's connected Google address; Matt Carbon does not request Gmail send permission.
- Employees connect Google and choose Calendar, deadline-email, and chat-email preferences from Settings. Open ticket deadlines sync to their primary Google Calendar; closing a ticket removes its event. Tickets without a due date do not have a calendar event.
- Google Calendar event writes require the employee's consent. Before offering this to external organizations, configure Google's OAuth consent screen and complete any verification Google requires for the requested Calendar scope.

## Work follow-up features

- Fresh installs also create `ticket_comments`, `ticket_activity`, and `user_notifications` through `database.sql`.
- Existing installs: import `feature_migration.sql` once in the Matt Carbon database after the chat/archive migrations.
- New links: Team workload, Notifications, ticket discussion/activity, and chat-to-ticket.
- New uploads have searchable extracted text. If you have server shell access and want old documents indexed too, run `php reindex_archive_documents.php` from this folder after importing the migration. Shared hosts without PHP CLI will still search existing documents by title and filename.

## PWA cache

The PWA scope is `/matt-carbon/`. After frontend changes, hard-refresh the browser or clear the Matt Carbon site data if an older shell remains cached. The service worker cache uses a Matt Carbon-specific name, separate from MAT.

## Operations

- Keep `includes/groq_config.php` and `certs` private; they are excluded by `.gitignore`.
- Back up `matt_carbon_db` and the `uploads` folder together.
- Run `cleanup_upload_chunks.php` from CLI only; web access returns 404.
- `database.sql` contains only the single-company bootstrap and does not import sample projects, demo accounts, or WAV files.
