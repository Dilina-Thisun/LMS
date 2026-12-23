"""Builds the DEMO dataset: 100 SYNTHETIC students (invented names, fake phone numbers) in Gampaha-district style, and their history.
  python demo/make_demo.py            writes demo/students_100.csv and demo/demo_history.sql
Load: Students > Import CSV (students_100.csv), then  mysql -uroot lms < demo/demo_history.sql  (adds 2 courses, 2 batches, enrolments,
attendance, quiz and exam results, invoices and payments for those students). Remove it all again with demo/remove_demo.sql.
These records are invented. Never present them as real institute data."""
import csv, datetime as dt, numpy as np
rng = np.random.default_rng(2026)
SING_M = "Nimal Kasun Chamara Dilshan Supun Isuru Tharindu Lahiru Sachith Ruwan Amila Buddhika Chathura Nuwan Dinesh Pasindu Hasitha Janith Kavindu Lakshan Malith Nadun Oshada Pubudu Randika Sandun Thilina Udara Yasiru".split()
SING_F = "Nadeesha Sanduni Dilini Hiruni Ishara Kavindi Madhavi Nimasha Oshadi Piumi Rashmi Sachini Thilini Udari Yasodha Anushka Chamodi Dinusha Gayani Imasha Lakmali Nethmi Randi Sewwandi Tharushi Vindya Amaya Bhagya Chathurika Dulanjali".split()
SING_L = "Perera Fernando Silva Jayasinghe Wijesinghe Rathnayake Gunawardena Dissanayake Karunaratne Samarasinghe Herath Bandara Weerasinghe Senanayake Amarasinghe Peiris De_Silva Wickramasinghe Ranasinghe Jayawardena Abeysekera Liyanage Gamage Kumara Madushanka Pathirana".split()
TAM_M = "Arun Kumar Rajan Suresh Vijay Thushan Kajan Prasath Sathish Dinesh".split(); TAM_F = "Priya Anitha Kavitha Meena Sharmila Thanuja Nirosha Janani".split(); TAM_L = "Selvam Rajendran Krishnan Sivalingam Thavarajah Nadarajah Pillai Kandasamy".split()
MUS_M = "Mohamed Ahamed Imran Farhan Rizwan Nazeer".split(); MUS_F = "Fathima Aisha Nusra Rizna Zainab Safna".split(); MUS_L = "Hameed Cassim Marikar Rahman Mansoor Lebbe Ismail".split()
TOWNS = "Gampaha Negombo Ja-Ela Wattala Kelaniya Minuwangoda Divulapitiya Katunayake Veyangoda Nittambuwa Ragama Kadawatha".split()
STREETS = "Main Street|Temple Road|Station Road|School Lane|Colombo Road|Church Road|Lake Road|Hospital Road|Market Road|Flower Road".split('|')

students = []
for i in range(1, 101):
    grp = 'S' if i <= 80 else ('T' if i <= 92 else 'M'); male = rng.random() < 0.5
    fn = rng.choice({'S': SING_M if male else SING_F, 'T': TAM_M if male else TAM_F, 'M': MUS_M if male else MUS_F}[grp])
    ln = rng.choice({'S': SING_L, 'T': TAM_L, 'M': MUS_L}[grp]).replace('_', ' ')
    gfn = rng.choice(SING_M if grp == 'S' else (TAM_M if grp == 'T' else MUS_M))
    dob = dt.date(1999, 1, 1) + dt.timedelta(days=int(rng.integers(0, 365 * 10)))
    students.append(dict(code=f'DM-{i:03d}', first_name=fn, last_name=ln, gender='Male' if male else 'Female', dob=dob.isoformat(), nic='',
                         phone=f'070000{i:04d}', email=f'student{i:03d}@example.invalid', address=f'No. {int(rng.integers(1, 200))}, {rng.choice(STREETS)}, {rng.choice(TOWNS)}',
                         guardian_name=f'{gfn} {ln}', guardian_phone=f'070100{i:04d}', status='active'))
cols = ['code', 'first_name', 'last_name', 'gender', 'dob', 'nic', 'phone', 'email', 'address', 'guardian_name', 'guardian_phone', 'status']
with open('demo/students_100.csv', 'w', newline='', encoding='utf-8') as f:
    w = csv.DictWriter(f, cols); w.writeheader(); w.writerows(students)

# ---------------- history ----------------
def d(s, n): return (dt.date.fromisoformat(s) + dt.timedelta(days=n)).isoformat()
sql = ["SET NAMES utf8mb4;",
 "INSERT IGNORE INTO categories(id,name) VALUES (60,'Demo: IT'),(61,'Demo: Languages');",
 "INSERT IGNORE INTO instructors(id,name,phone) VALUES (60,'Demo Instructor A','0700000001'),(61,'Demo Instructor B','0700000002');",
 "INSERT IGNORE INTO courses(id,code,title,category_id,description,fee,duration,status,created_at) VALUES (60,'DEMO-IT','Diploma in Information Technology (demo)',60,'Synthetic demo course',30000,'3 months','published','2026-01-01 09:00:00'),(61,'DEMO-EN','Spoken English (demo)',61,'Synthetic demo course',18000,'3 months','published','2026-09-01 09:00:00');",
 "INSERT IGNORE INTO batches(id,course_id,name,instructor_id,start_date,end_date,schedule,capacity,status) VALUES (60,60,'IT Jan-Apr 2026 (demo)',60,'2026-01-05','2026-04-05','Mondays and Wednesdays',80,'completed'),(61,61,'English Oct-Jan (demo)',61,'2026-10-05','2027-01-05','Saturdays',40,'running');",
 "INSERT IGNORE INTO quizzes(id,course_id,title,pass_pct,minutes,created_at) VALUES (60,60,'IT quiz 1',50,0,NOW()),(61,60,'IT quiz 2',50,0,NOW()),(62,60,'IT quiz 3',50,0,NOW()),(63,61,'English quiz 1',50,0,NOW()),(64,61,'English quiz 2',50,0,NOW());",
 "INSERT IGNORE INTO exams(id,course_id,title,max_marks,exam_date) VALUES (60,60,'IT final exam',100,'2026-04-05');"]
plan = {60: ('2026-01-05', 14, 10000, 3, 70, [20, 41, 70], 60), 61: ('2026-10-05', 8, 6000, 3, 30, [20, 41], 63)}
sess_id = {}
for b, (start, ns, *_rest) in plan.items():
    for k in range(ns):
        sess_id[(b, k)] = b * 100 + k; sql.append(f"INSERT IGNORE INTO att_sessions(id,batch_id,`date`,topic) VALUES ({b * 100 + k},{b},'{d(start, 7 * k)}','Week {k + 1}');")
eid = 3000; iid = 3000; pid = 3000; idx = 0
for b, (start, ns, inst, ninst, count, qdays, q0) in plan.items():
    for _ in range(count):
        s = students[idx]; idx += 1; eid += 1
        ab, money = rng.normal(), rng.normal()
        z = -1.9 - 0.9 * ab + 0.9 * max(money, 0) + rng.normal(0, 0.6)
        bad = rng.random() < 1 / (1 + np.exp(-z))
        status = ('dropped' if rng.random() < 0.6 else 'completed') if (b == 60 and bad) else ('completed' if b == 60 else 'active')
        comp = f"'{d(start, 90)}'" if status == 'completed' else 'NULL'
        sql.append(f"INSERT IGNORE INTO enrollments(id,student_id,batch_id,enrolled_at,status,completed_at) VALUES ({eid},(SELECT id FROM students WHERE code='{s['code']}'),{b},'{start} 09:00:00','{status}',{comp});")
        pa = float(np.clip(0.88 - (0.30 if bad else 0) + 0.06 * ab, 0.15, 0.99))
        for k in range(ns):
            if status == 'dropped' and k > ns * 0.7: st = 'A'
            else: st = 'P' if rng.random() < pa else ('L' if rng.random() < 0.15 else 'A')
            sql.append(f"INSERT IGNORE INTO att_marks(session_id,enrollment_id,status) VALUES ({sess_id[(b, k)]},{eid},'{st}');")
        base = float(np.clip(68 + 12 * ab - (18 if bad else 0) + rng.normal(0, 7), 5, 98))
        for qi, day in enumerate(qdays):
            if status == 'dropped' and qi == len(qdays) - 1: continue
            sc = float(np.clip(base + rng.normal(0, 8), 0, 100)) / 10
            sql.append(f"INSERT INTO quiz_attempts(quiz_id,enrollment_id,score,total,taken_at,answers) VALUES ({q0 + qi},{eid},{sc:.1f},10,'{d(start, day)} 10:00:00','{{}}');")
        if b == 60 and status == 'completed':
            sql.append(f"INSERT IGNORE INTO exam_marks(exam_id,enrollment_id,marks) VALUES (60,{eid},{float(np.clip(base + rng.normal(0, 6), 5, 99)):.0f});")
        for m in range(ninst):
            iid += 1; due = d(start, 30 * m)
            sql.append(f"INSERT IGNORE INTO invoices(id,enrollment_id,student_id,title,amount,due_date,created_at) VALUES ({iid},{eid},(SELECT id FROM students WHERE code='{s['code']}'),'Instalment {m + 1}',{inst},'{due}','{start} 09:00:00');")
            late = rng.random() < (0.15 + 0.35 * max(money, 0) + (0.2 if bad else 0))
            if late and rng.random() < 0.6: continue
            pid += 1; sql.append(f"INSERT IGNORE INTO payments(id,receipt_no,invoice_id,student_id,amount,method,paid_at) VALUES ({pid},'DEMO-R{pid}',{iid},(SELECT id FROM students WHERE code='{s['code']}'),{inst},'Cash','{d(due, int(rng.integers(20, 60)) if late else int(rng.integers(0, 4)))}');")
open('demo/demo_history.sql', 'w', encoding='utf-8').write("\n".join(sql) + "\n")
open('demo/remove_demo.sql', 'w').write("-- Removes every demo record (students DM-001..DM-100 and the demo courses, batches, quizzes, exams, instructors, categories).\nDELETE FROM students WHERE code LIKE 'DM-%';\nDELETE FROM courses WHERE id IN (60,61);\nDELETE FROM instructors WHERE id IN (60,61);\nDELETE FROM categories WHERE id IN (60,61);\n")
print('students_100.csv, demo_history.sql:', len(sql), 'statements')
