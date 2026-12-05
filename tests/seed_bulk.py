"""Fills a database with SYNTHETIC demo records (90 students) so the dashboard, the early-warning export and the load test have
something to work on. Usage:  python seed_bulk.py | mysql -uroot lms     Never import into a database that holds real records."""
import numpy as np, datetime as dt
rng = np.random.default_rng(7)
out = ["SET NAMES utf8mb4;",
       "INSERT IGNORE INTO categories(id,name) VALUES (50,'Demo');",
       "INSERT IGNORE INTO instructors(id,name) VALUES (50,'Demo Instructor');",
       "INSERT IGNORE INTO courses(id,code,title,category_id,description,fee,duration,status,created_at) VALUES (50,'DEMO50','Demo Diploma',50,'Synthetic demo course',30000,'3 months','published','2026-01-01 09:00:00');",
       "INSERT IGNORE INTO batches(id,course_id,name,instructor_id,start_date,end_date,schedule,capacity,status) VALUES (50,50,'DEMO Jan-Apr 2026',50,'2026-01-05','2026-04-05','Mondays',60,'completed'),(51,50,'DEMO Oct-Jan',50,'2026-10-05','2027-01-05','Mondays',60,'running');",
       "INSERT IGNORE INTO quizzes(id,course_id,title,pass_pct,minutes,created_at) VALUES (50,50,'Demo quiz 1',50,0,NOW()),(51,50,'Demo quiz 2',50,0,NOW()),(52,50,'Demo quiz 3',50,0,NOW());",
       "INSERT IGNORE INTO exams(id,course_id,title,max_marks,exam_date) VALUES (50,50,'Demo final exam',100,'2026-04-05');"]
def d(s, n): return (dt.date.fromisoformat(s) + dt.timedelta(days=n)).isoformat()
sid = eid = iid = pay = 1000
sess = {50: [], 51: []}
n = 1
for b, start, ns in ((50, '2026-01-05', 12), (51, '2026-10-05', 8)):
    for k in range(ns):
        out.append(f"INSERT IGNORE INTO att_sessions(id,batch_id,`date`,topic) VALUES ({b * 100 + k},{b},'{d(start, 7 * k)}','Week {k + 1}');"); sess[b].append((b * 100 + k, d(start, 7 * k)))
for b, start, count in ((50, '2026-01-05', 60), (51, '2026-10-05', 30)):
    for _ in range(count):
        ab, money = rng.normal(), rng.normal()
        sid += 1; eid += 1
        z = -1.7 - 0.9 * ab + 0.9 * max(money, 0) + rng.normal(0, 0.6)
        bad = rng.random() < 1 / (1 + np.exp(-z))
        status = ('dropped' if rng.random() < 0.6 else 'completed') if (b == 50 and bad) else ('completed' if b == 50 else 'active')
        out.append(f"INSERT IGNORE INTO students(id,code,first_name,last_name,status,created_at) VALUES ({sid},'DEMO-{n:04d}','Demo{n}','Student','active','2026-01-01 10:00:00');"); n += 1
        out.append(f"INSERT IGNORE INTO enrollments(id,student_id,batch_id,enrolled_at,status,completed_at) VALUES ({eid},{sid},{b},'{start} 09:00:00','{status}',{'NULL' if status != 'completed' else repr(d(start, 90))});")
        pa = float(np.clip(0.88 - (0.30 if bad else 0) + 0.06 * ab, 0.15, 0.99))
        for k, (sidn, day) in enumerate(sess[b]):
            if status == 'dropped' and k > len(sess[b]) * 0.7: st = 'A'
            else: st = 'P' if rng.random() < pa else ('L' if rng.random() < 0.15 else 'A')
            out.append(f"INSERT IGNORE INTO att_marks(session_id,enrollment_id,status) VALUES ({sidn},{eid},'{st}');")
        base = float(np.clip(68 + 12 * ab - (18 if bad else 0) + rng.normal(0, 7), 5, 98))
        qdays = [d(start, 20), d(start, 41), d(start, 70)] if b == 50 else [d(start, 20), d(start, 41)]
        for qi, day in enumerate(qdays):
            if status == 'dropped' and qi == 2: continue
            sc = float(np.clip(base + rng.normal(0, 8), 0, 100)) / 10
            out.append(f"INSERT INTO quiz_attempts(quiz_id,enrollment_id,score,total,taken_at,answers) VALUES ({50 + qi},{eid},{sc:.1f},10,'{day} 10:00:00','{{}}');")
        if b == 50 and status == 'completed':
            out.append(f"INSERT IGNORE INTO exam_marks(exam_id,enrollment_id,marks) VALUES (50,{eid},{float(np.clip(base + rng.normal(0, 6), 5, 99)):.0f});")
        for m in range(3):
            iid += 1; due = d(start, 30 * m)
            out.append(f"INSERT IGNORE INTO invoices(id,enrollment_id,student_id,title,amount,due_date,created_at) VALUES ({iid},{eid},{sid},'Instalment {m + 1}',10000,'{due}','{start} 09:00:00');")
            late = rng.random() < (0.15 + 0.35 * max(money, 0) + (0.2 if bad else 0))
            if late and rng.random() < 0.6: continue                     # never paid
            pay += 1; out.append(f"INSERT IGNORE INTO payments(id,receipt_no,invoice_id,student_id,amount,method,paid_at) VALUES ({pay},'DEMO-R{pay}',{iid},{sid},10000,'Cash','{d(due, int(rng.integers(20, 60)) if late else int(rng.integers(0, 4)))}');")
print("\n".join(out))
