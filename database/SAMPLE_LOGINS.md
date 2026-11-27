# SNU-GM — Sample logins (local testing only)

Login page: http://localhost/SNUGM/auth/login.php
Data loaded by `database/seed_somali_sample.php` (run: `C:\xampp\php\php.exe database\seed_somali_sample.php`).
Change these passwords before going live.

| Role | Username | Password |
|---|---|---|
| Social Affairs Officer | najka | 12345 |
| All 24 sample students (any role below) | SNU2026001 … SNU2026024 | Student@123 |

## Students (24) — every account is activated

| Student ID | Name | Batch / Semester | Role |
|---|---|---|---|
| SNU2026001 | Ahmed Abdullahi Farah | B1 Computer Science · Semester 7 | Student |
| SNU2026002 | Hodan Mohamed Ali | B1 · Semester 7 | Candidate — Vice President |
| SNU2026003 | Abdirahman Hassan Nur | B1 · Semester 7 | Candidate — Student Union President |
| SNU2026004 | Fartun Abdi Warsame | B1 · Semester 7 | Student |
| SNU2026005 | Mohamed Osman Jama | B1 · Semester 7 | **Chairperson** |
| SNU2026006 | Sahra Ahmed Yusuf | B1 · Semester 7 | Attendance Taker (Science: CS + IT) |
| SNU2026007 | Abdiqani Ali Hirsi | B2 Business Administration · Semester 5 | Student |
| SNU2026008 | Ifrah Mohamud Aden | B2 · Semester 5 | Candidate — Student Union President |
| SNU2026009 | Yasin Abdikarim Guled | B2 · Semester 5 | Attendance Taker (Economics & Management) |
| SNU2026010 | Nimco Hassan Ismail | B2 · Semester 5 | Student |
| SNU2026011 | Liban Ahmed Dirie | B2 · Semester 5 | Student |
| SNU2026012 | Khadra Omar Elmi | B2 · Semester 5 | Student (Absent today) |
| SNU2026013 | Hamdi Abdirashid Muse | B3 Nursing & Midwifery · Semester 3 | Attendance Taker (Health Sciences + Law) |
| SNU2026014 | Mukhtar Yusuf Abdi | B3 · Semester 3 | Candidate — Vice President |
| SNU2026015 | Ayaan Mohamed Sheikh | B3 · Semester 3 | Student |
| SNU2026016 | Sharmarke Ali Samatar | B3 · Semester 3 | Student |
| SNU2026017 | Deeqa Abdullahi Ibrahim | B3 · Semester 3 | **Chairperson** |
| SNU2026018 | Bashir Hassan Gedi | B3 · Semester 3 | Student (Absent today) |
| SNU2026019 | Zakariye Mohamed Abdi | B4 Law · Semester 5 | Candidate — Student Union President |
| SNU2026020 | Hibaaq Ahmed Jimale | B4 · Semester 5 | Student |
| SNU2026021 | Abdiwali Farah Ismail | B4 · Semester 5 | Student |
| SNU2026022 | Najma Osman Hussein | B4 · Semester 5 | Student |
| SNU2026023 | Guled Abdirizak Omar | B4 · Semester 5 | Student |
| SNU2026024 | Ubah Abdi Mohamed | B4 · Semester 5 | Student (Absent today) |

Election: "SNU GALMUDUG STUDENT UNION ELECTION 2026" — Active, 14 Nov – 5 Dec 2026.
Positions: Vice President (2 candidates), Student Union President (3).
To vote a student must be **Present** today: 21 were marked Present and 3 Absent on 21 Nov 2026.
Sample phones: odd students `61 50000xx`, even students `77 50000xx` (e.g. SNU2026001 = 061 500 0001, SNU2026002 = 077 500 0002).
SMS is in **test mode** (`config/sms.php`): Sign Up / Forgot Password codes are not really sent, they appear in **Settings -> SMS Test Outbox**.
Before switching `SMS_MODE` to `'gateway'`, replace these sample numbers with the students' real numbers (or delete the sample students).
