# User manual (deliverable D6, part 1)
For administrators and staff. About one hour of training is enough. Every screen has the same layout: menu on the left, actions at the top of each page.

## 1. Starting
Open the system in the browser (PHPDesktop window or `http://localhost/`). Log in as `admin`. On the first login choose a new password. Open **Settings** and enter the institute name, logo and the grading scale (A/B/C/S/F with minimum percentages).

## 2. Daily work
| Task | Where | Steps |
|---|---|---|
| Add a student | Students > New | Fill the name and phone, Save. The student code is created automatically. |
| Import many students | Students > Import CSV | Download the template, fill one row per student (only first_name is required), choose the file. Students whose code or NIC already exist are skipped; the page lists any rows with problems. |
| Enrol into a batch | Enrollment > New | Choose student and batch, choose the fee plan (instalments), Save. Monthly invoices are created. |
| Take a payment | Fees > open the invoice > Record payment | Enter amount and method. Partial payments are allowed. **Print receipt** opens the receipt. |
| See who owes money | Fees > Overdue, or Reports > Outstanding fees | Export CSV for the owner. |
| Attendance | Attendance > choose batch and date | Mark P (present), L (late) or A (absent) for each student, Save. |
| Quiz | Assessments > Quizzes > New | Add questions (multiple choice, true/false, short answer), set pass mark, Publish. |
| Marks | Assessments > Assignments / Exams | Enter marks. The **Gradebook** shows percentage and grade. |
| Certificate | Enrollment > open a completed enrolment > Certificate | A QR code and number are printed; anyone can verify the number on the verify page. |
| Announcement | Announcements > New | Tick *Pinned* to show it on the dashboard. |

## 3. Early-warning alerts (AI)
1. Record attendance, quiz marks and payments as usual.
2. Open the **Dashboard** and find **At-risk students**. Press **Update risk scores** (about once a week, or after marking a batch).
3. Each name shows *high* or *medium* with the reasons, for example "attendance 62%, 35% of fees overdue". Click the name to open the enrolment.
4. Talk to the student or guardian. The score is advice, not a decision. A low score does not guarantee success.
The footer shows which method scored: *model* (trained), or *rule* (attendance below the threshold) when no trained model is installed.

## 4. Draft quiz questions with AI
1. Assessments > Quizzes > open a quiz > **Draft questions with AI** (needs internet and an AI key; if it says the feature is off, ask the administrator).
2. Tick the lessons to use (or paste text), choose how many questions and which types, press **Draft questions**.
3. Each draft appears below. Read it. Fix the question, the options or the correct answer if needed. Give a rating from 1 to 5.
4. Press **Add to quiz** or **Reject**. Nothing reaches students until you add it. Always check the correct answer: the AI can be wrong.
No student information is sent, only the lesson text.

## 5. Reports and exports
Reports has income, outstanding fees, courses, attendance, gradebook and transcript. Each has an **Export CSV** button that opens in Excel. *AI data* exports the anonymised data used by the evaluation.

## 6. Backup and restore (administrator)
Backup > **Download full backup (.zip)** weekly and keep it on a USB drive. A database copy is also saved automatically every day. To restore, Backup > Restore, choose the .zip. The system saves the current data first.

## 7. Problems
| Message | Meaning |
|---|---|
| Database problem | MySQL is not running. Start it (XAMPP control panel) and reload. |
| AI drafting is switched off | No AI key in `app/config.local.php`. |
| Could not reach the AI service | No internet. Create the quiz by hand. |
| Nothing to score yet | No attendance or marks recorded for the running batches. |
