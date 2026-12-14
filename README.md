# Student Collaborator

## Requirements
- XAMPP with Apache, PHP 8+, and MySQL
- Access to this folder at `C:\xampp\htdocs\student\student-collaborator`

## Installation
1. Start Apache and MySQL in the XAMPP Control Panel.
2. Open `http://localhost/student/student-collaborator/setup.php`.
3. If setup reports an authentication error, use phpMyAdmin to confirm the MySQL `root` credentials, then update `DB_USER` and `DB_PASS` in `config/database.php` and `setup.php`.
4. Alternatively, import `database/student_collaborator.sql` in phpMyAdmin.
5. Open `http://localhost/student/student-collaborator/`.

## First use
Create an account with `register.php` and upload a student ID card. Registrations wait for an administrator's review; a pending account cannot sign in until approved. Once approved, students can create projects and groups, add tasks, share resources, send direct messages, and discover students.

## Workspace interface
Authenticated pages share a responsive sidebar and top navigation with global search, recent notifications, a profile menu, and a saved light/dark theme preference. The student dashboard and admin control center use current database records; admin analytics include date-filtered registration/project/group trends, task completion, university and category breakdowns, safe percentage rates, group activity, and moderation reports.

The admin control center is available at both `/admin` and `/admin.php` when Apache `mod_rewrite` and `.htaccess` overrides are enabled.

## Student ID review
1. Run `setup.php` once after updating the application. It applies idempotent additive migrations for verification history, account activity, project moderation, task completion timestamps, team-linked projects, and report/request tables.
2. Register a trusted reviewer account, then use phpMyAdmin to promote it:
   ```sql
   UPDATE student_collaborator.users
   SET account_role = 'Admin', verification_status = 'Approved'
   WHERE email = 'reviewer@example.edu';
   ```
3. Sign in as that reviewer and open **Student verification** in the admin sidebar. Preview each uploaded card privately in the review page (or download it), then approve or reject the application. Administrators can also preview or download a student's ID card from that student's profile. A rejection requires a reason, which is shown to the student when they sign in. Student ID uploads are not directly web-accessible.

There is no university verification API configured, so the app does not claim to validate student status automatically. The reviewer determines validity by checking the uploaded card.
If an approved student's stored ID card is missing or unreadable, they can re-upload it from their own profile. The replacement returns the account to Pending until an administrator reviews it.

## Email notifications
When an administrator sends a direct message to a student, the app attempts to email the student's account address. Set a valid admin contact email in **Admin settings → General settings**, and configure PHP's `mail()` transport (for example, SMTP in XAMPP's `php.ini`) for delivery. If sending fails, the message remains available in the app and the administrator sees a warning; a successful `mail()` result means it was accepted by the configured transport, not guaranteed delivered.

## Group collaboration
- Browse active groups from **Teams**, request to join, or review invitations sent by a group owner/admin.
- Group owners and admins can review join requests and invite verified students. Owners can transfer leadership; owners/admins can remove members according to their role.
- Members can post to the team discussion, create group tasks, and create team-linked projects. Group membership controls access to team project workspaces and assigned project tasks.
- Group suspensions make groups undiscoverable and prevent new requests, invitations, projects, and task changes. Existing members can still review the group workspace.
- `setup.php` adds the nullable `projects.team_id` link and foreign key without recreating existing project data.

## Security and uploads
- Passwords use `password_hash()` and `password_verify()`.
- Important forms use CSRF tokens.
- Database queries use PDO prepared statements.
- Two-factor authenticator sign-in has been removed; accounts use email and password. Run `setup.php` once after updating to remove legacy authenticator settings.
- Student ID cards (JPG, PNG, or PDF, up to 2 MB) are stored in `assets/uploads/student-ids/`, denied direct web access, and streamed through the admin-only review handler.
- Users can add, replace, or remove a JPG, PNG, or WebP profile photo (up to 5 MB) from their own profile page. Profile photos are stored separately from private student ID cards and shown on profile cards and workspace avatars.
- Resource uploads are limited to 10 MB and supported document/image/archive extensions.
