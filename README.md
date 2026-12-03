# Somalia National University Galmudug Branch
## Students Voting Management System

A PHP 8 + MySQL (PDO) Student Union election system with three role-based
portals: **Admin**, **Lecturer** and **Student (Voter)**. A candidate is a
student who logs in as a student and sees their own results under **My Votes**.

Adapted from the Shire Jama Secondary School voting system (by Najiib and Farah)
for a university structure.

## What changed from the school version

| School version | University version (SNUGM) |
|---|---|
| Classes: Form One–Four (fixed) | **Faculties** — add/edit/delete on *Faculties & Departments* |
| Streams: A–G (fixed) | **Departments** inside each faculty |
| Teachers / Form Masters | **Lecturers** |
| Head Boy / Head Girl + deputies (gender-restricted) | Student Union President, Vice President, Secretary General, Finance Secretary (no gender rule; add more on *Positions*) |
| IDs SH26 / SHC26 / SHTH26 / SHSS- | **SNU26** / **SNUC26** / **SNUL26** / **SNUGM-** |
| Database `shire_jama_voting` | Database **`snugm_voting`** |

Internally the tables keep their old names for code compatibility:
`classes` = faculties, `sections` = departments, `class_sections` = faculty→department
link, `teachers` = lecturers. Each faculty has a short `code` (e.g. FCIT).

## Installation (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Keep this folder at `C:\xampp\htdocs\SNUGM\`.
3. Import the database:
   ```bash
   "C:\xampp\mysql\bin\mysql.exe" -u root < "C:\xampp\htdocs\SNUGM\database\schema.sql"
   ```
4. If your MySQL login differs from `root` / no password, edit `config/database.php`.
5. Open `http://localhost/SNUGM/`.

## Default logins (change them!)

| Role | Username | Password |
|---|---|---|
| Admin | `admin` | `Admin@12345` |
| Demo students | `SNU2026001` … `SNU2026004` | `Student@123` |

New students get: username = Student ID, password = last 5 digits of the Voter ID.
New lecturers get: password = last 4 digits of their phone number.

## Before real use

- Replace the **sample faculties/departments** with the branch's real ones
  (Admin → Faculties & Departments).
- The official crest is in `img/logo/`; the web copy used by the app is
  `uploads/school/snugm_logo.png` (change it any time in Admin → Settings).
- Put the official **stamp image** at `img/stamp.jpeg` (the Result Paper shows an
  empty stamp box until then) and a real campus photo at `assets/images/campus.jpg`.
- Delete the demo students, election and candidates.
- The *Reset Votes* page is only available to the admin username `najka`
  (`includes/permissions.php`, `VOTE_RESET_OWNER_USERNAME`). Create that admin
  account or change the constant.

## Voting rules (enforced by the server, see `includes/voting.php`)

1. Student exists and is **Active**
2. Student is marked **Present** today (attendance taken by a lecturer or admin)
3. An election is **Active** and today is within its start/end dates
4. One vote **per position** per election (`UNIQUE(election_id, student_id, position_id)`)
5. The chosen candidate belongs to the election and is **Active**

## Setup after cloning

1. Put the folder in `C:\xampp\htdocs\SNUGM` and start Apache + MySQL in XAMPP.
2. Create the database: import `database/schema.sql` in phpMyAdmin (it creates `snugm_voting`).
3. Add the data in this order: Organization -> Faculties, then Batches, then Students (Student ID, Name, Gender, Faculty, Telephone, Batch).
4. Email (optional, not used for codes any more): copy `config/mail.example.php` to `config/mail.php`
   and fill in the Gmail address and Google App Password. `config/mail.php` is ignored by git, so secrets never reach GitHub.
5. SMS (Sign Up / Forgot Password codes go by SMS to the student's Hormuud 61/77 number): copy `config/sms.example.php`
   to `config/sms.php`. It starts in **test mode** (codes appear in Settings -> SMS Test Outbox).
   For real SMS with the **Hormuud SMS API** (https://business.hormuud.com/): copy the API username and
   "API PASSWORD" from your profile there, register a Sender ID and wait for approval, put the three values in
   `config/sms.php` and set `SMS_MODE` to `'hormuud'`. Then use Settings -> "Send Test SMS".
   `config/sms.php` is ignored by git, so the API password never reaches GitHub.
6. Open http://localhost/SNUGM/
