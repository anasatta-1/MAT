# Matt Carbon

Matt s, and follow-up work. It runs as a PHP and MySQL application with its own `matt_carbon_db` database. Matt Carbon is separate from MAT and does not use MAT's database.

This guide starts with **Madar**, Matt Carbon's AI assistant, then describes the rest of the workspace and how its parts fit together.

## Madar AI assistant
Carbon is a self-hosted company workspace for projects, tasks, teams, conversations, meeting record
Madar helps people find information and move work forward using the company data they are permitted to see. It supports English and Arabic, text and browser voice interaction, and an Arabic right-to-left layout.

### Ask questions and continue the conversation

- Ask about visible projects, tasks, team workload, overdue work, owners, and reported blockers.
- Get suggested next questions or actions after an answer. Select a suggestion to continue the conversation.
- Open saved conversations later, start a new conversation, or delete a conversation you own.
- Use reusable prompts for overdue work, project updates, unassigned tasks, and drafting a reminder.

Madar uses current Matt Carbon workspace data for company-specific answers. Answers are limited by the signed-in user's access. Madar can also optionally search a separate, developer-managed company knowledge base; this is intended for approved reference material such as policies, company details, and employee guidance.

### Review before Madar acts

Madar can prepare actions to:

- Create a project in an authorized department, with a description, goals, and eligible members.
- Create and assign a ticket in a visible project, including priority and due date.
- Send a direct Matt Carbon chat message to a selected colleague.

Before execution, Madar shows an editable review card. The user can change the proposed details, confirm, or cancel. Madar checks permissions and selected records again when the user confirms. Confirmed actions show their outcome and links to the created project, ticket, or chat. Database changes in one approved action batch use a transaction and roll back if a database operation fails. Google email or calendar notifications happen after the database commit and cannot be recalled by a database rollback.

### Meeting summaries and follow-ups

Paste meeting notes or a transcript into Madar. It can return a concise summary, decisions, and proposed follow-up tasks. Madar proposes tickets only for clear commitments; each task remains editable and requires confirmation before it is created. If the project or owner is unclear, Madar can ask for that information.

Meeting notes submitted to Madar are stored in that user's saved Madar conversation. They are separate from the shared Archive unless the user separately saves a record there.

### Project briefings

Choose a project to see a compact briefing with its status, goals, reported blockers, visible owners, open tasks, and overdue tasks. Ticket and project links take the user to the corresponding Matt Carbon records. The briefing uses the same project access rules as the rest of the workspace.

### Weekly manager reports

Managers can opt in to a weekly report from Madar. The report summarizes recent ticket activity, open and completed work, overdue and unassigned tasks, team workload, and project risks. Madar saves each report as a private conversation and adds a link to the in-app Notifications page. Reports run on Monday by default and use the language selected when the manager enables the report.

For recurring delivery, the server must run [`tools/generate_madar_weekly_reports.php`](tools/generate_madar_weekly_reports.php) daily through Windows Task Scheduler or an equivalent scheduler. The script only creates a report on its configured weekday (Monday by default) and only once that day. See [SETUP.md](SETUP.md) for the command and timezone setting.

### Optional company knowledge, separate from Archive

Madar's company knowledge store is a private, developer-managed retrieval system. Developers index approved company documents from the server; employees do not upload these documents through the website. The source documents are kept outside the public website folder. Madar retrieves relevant excerpts when company knowledge search is enabled.

The knowledge store is separate from the user-facing Archive:

- **Company knowledge** is curated by developers for reference answers such as company policies and employee guidance.
- **Archive** holds recordings, notes, and project documents shared through normal Matt Carbon workflows.

Company knowledge search is optional and requires server configuration. It is disabled until configured. See the knowledge section in [SETUP.md](SETUP.md).

### Voice and language

Voice mode uses speech recognition and speech synthesis provided by the browser and device. Users can interrupt spoken output. Browser language support varies; microphone access requires HTTPS on a remote site (localhost is suitable during development).

The interface supports Arabic and English, including Madar's prompts and review controls. Arabic uses right-to-left layout while chat message alignment remains stable. Madar AI requests use the server-configured Groq API key; optional company-knowledge embeddings use a server-configured OpenAI API key. API keys are not entered by employees in the browser.

## The rest of Matt Carbon

### Overview

The overview provides a starting point for current work and links into the user's projects, tasks, team, notifications, and Madar.

### Projects and tickets

- Organize projects by department and track their status, goals, members, and reported bottlenecks.
- Create tickets under projects, assign owners, set priorities and expected dates, and record descriptions and expected outcomes.
- Track ticket status, subtasks, comments, and activity history.
- Open a project's ticket list, filter work, and review ticket details and updates.
- Access is scoped to each person's role, department, project membership, and assigned work.

### Teams and departments

- Organize employees into departments and manage department assignments.
- Managers and department leads can review team activity and workload within their authorized scope.
- Review open and overdue work by employee, and use manager views and metrics to understand work distribution.
- Team settings support employee account and PIN management for authorized managers.

### Chats and notifications

- Send private one-to-one text messages to colleagues.
- Share documents and voice messages in a chat. Chat attachments remain in the conversation and are not added to the audio Archive.
- Convert a chat message into a project ticket when follow-up work is needed.
- Receive in-app updates for assignments and activity. Optional Google notifications depend on each employee's preferences.

### Actions and quick capture

The Actions area is for fast capture during or after meetings:

- Record audio against a project.
- Save a short project note.
- Upload a project document to the Archive.

These records can later be searched and reviewed. AI suggestions can help turn supported notes and documents into follow-up tickets; the suggestions are reviewed before becoming tickets.

### Archive

The Archive provides searchable access to authorized recordings, transcripts, notes, and project documents. Audio can be recorded, transcribed, and translated where the configured AI service supports it. Supported project-document uploads include PDF, DOCX, ODT, TXT, and CSV, up to 20 MB. Scanned PDFs require OCR before their text can be analyzed.

Archive content is separate from Madar's curated company knowledge base. The Archive is for shared project records; the knowledge base is for developer-indexed reference documents.

### Workload, audit, and settings

- **Workload:** Review personal or team assignments and overdue work, depending on permissions.
- **Interaction log:** Authorized managers can review page visits and interactions. PIN values are not recorded.
- **Settings:** Configure personal preferences and optional integrations, including Google account connections and notification preferences.

### Mobile and installable app

Matt Carbon pages adapt to desktop and mobile screens. A focused mobile experience supports recording, notes, and document capture. The web app manifest and service worker support installation and cached app-shell access. Browser recording on remote devices requires HTTPS.

## Privacy, access, and integrations

- PIN sign-in uses password hashes. Role, department, and project scope checks control access to company data.
- Madar action requests are validated on the server; the browser cannot execute an action by itself.
- Audio, Archive documents, and chat attachments use protected routes and permission checks.
- AI credentials are configured on the server. Outbound AI requests use TLS certificate verification.
- Google Calendar access is optional and employee-authorized. Employees choose whether Matt Carbon syncs ticket deadlines or sends supported email notifications.
- Matt Carbon uses its own database and is separate from MAT's data store.

## Getting started

For WampServer installation, database setup, AI configuration, migrations, private company-knowledge indexing, Google integration, storage permissions, and scheduled jobs, follow [SETUP.md](SETUP.md).

The fresh-install schema and initial company records are in [`database.sql`](database.sql). Existing installations may need feature-specific migration files before the corresponding feature is available. In particular, recurring Madar reports require [`madar_reports_migration.sql`](madar_reports_migration.sql); the saved-conversation and action-review feature requires [`madar_conversations_migration.sql`](madar_conversations_migration.sql).

Matt Carbon is built with PHP 8.1+, MySQL or MariaDB, HTML, CSS, and browser JavaScript. Groq, OpenAI embeddings, Google OAuth/Calendar, and authenticated SMTP are optional services that require server-side configuration.
