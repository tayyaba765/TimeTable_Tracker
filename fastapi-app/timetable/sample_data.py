"""
The school from teachers-subjects.xlsx: Grades 1-8 x (Red, Blue) = 16 sections, 32 teachers, 14 subjects.
Used for standalone testing of the engine (Laravel seeds the same data into its database).
"""
SUBJECTS = [
    # id, name, periods/week, grade_from, grade_to, room, double, morning
    (1, "English", 5, 1, 8, None, False, True),
    (2, "English Grammar", 4, 1, 8, None, False, False),
    (3, "Urdu", 5, 1, 8, None, False, False),
    (4, "Urdu Grammar", 4, 1, 8, None, False, False),
    (5, "Mathematics", 5, 1, 8, None, False, True),
    (6, "Science Theory", 4, 1, 8, None, False, True),
    (7, "Science Lab", 1, 1, 8, "science_lab", False, False),
    (8, "Computer Theory", 1, 1, 8, None, False, False),
    (9, "Computer Lab", 2, 1, 8, "computer_lab", True, False),
    (10, "Islamiat", 4, 1, 8, None, False, False),
    (11, "Quran", 1, 1, 8, None, False, True),
    (12, "SST", 5, 1, 4, None, False, False),
    (13, "Geography", 4, 5, 8, None, False, False),
    (14, "History", 4, 5, 8, None, False, False),
]

TEACHERS = {  # name -> qualified subject names (from the "Subjects Taught" column)
    "Ayesha Tariq": ["English", "English Grammar"],
    "Hina Malik": ["English", "English Grammar"],
    "Sana Farooq": ["English", "English Grammar"],
    "Kiran Waheed": ["English", "English Grammar"],
    "Amna Sheikh": ["English", "English Grammar"],
    "Mehwish Hayat": ["English", "English Grammar", "SST"],
    "Bilal Ahmed": ["Mathematics"],
    "Kamran Shah": ["Mathematics"],
    "Tariq Mehmood": ["Mathematics"],
    "Faisal Iqbal": ["Mathematics", "Science Theory", "Science Lab"],
    "Zara Siddiqui": ["Science Theory", "Science Lab"],
    "Rabia Anwar": ["Science Theory", "Science Lab"],
    "Fatima Zahra": ["Science Theory", "Science Lab"],
    "Zeeshan Haider": ["Science Lab", "Computer Lab"],
    "Nadia Javed": ["Computer Theory", "Computer Lab", "SST"],
    "Salman Yousaf": ["Computer Theory", "Computer Lab", "SST"],
    "Daniyal Abbas": ["Computer Theory", "Computer Lab", "SST"],
    "Fahad Mustafa": ["Computer Theory", "Computer Lab", "Geography"],
    "Usman Ali": ["Urdu", "Urdu Grammar"],
    "Sadia Khan": ["Urdu", "Urdu Grammar"],
    "Hamza Raza": ["Urdu", "Urdu Grammar"],
    "Mahnoor Butt": ["Urdu", "Urdu Grammar"],
    "Waqas Akram": ["Urdu", "Urdu Grammar"],
    "Sidra Aslam": ["Urdu", "Urdu Grammar", "Islamiat", "Quran"],
    "Adeel Hussain": ["Islamiat", "Quran"],
    "Junaid Jamshed": ["Islamiat", "Quran"],
    "Bushra Naeem": ["Islamiat", "Quran"],
    "Omar Farooq": ["Geography", "History"],
    "Hassan Riaz": ["Geography", "History"],
    "Maryam Nawaz": ["History", "Quran"],
    "Imran Qureshi": ["History", "Geography", "SST"],
    "Nimra Chaudhry": ["History", "Geography", "SST"],
}


def build_payload(days=6, periods=8):
    name_to_sid = {s[1]: s[0] for s in SUBJECTS}
    teachers = []
    quals = {s[0]: [] for s in SUBJECTS}
    for i, (name, subs) in enumerate(TEACHERS.items(), start=1):
        teachers.append({"id": i, "name": name, "max_periods_per_day": 6, "max_periods_per_week": 30})
        for sn in subs:
            quals[name_to_sid[sn]].append(i)
    subjects = [{"id": sid, "name": n, "periods_per_week": ppw, "grade_from": gf, "grade_to": gt,
                 "room": room, "double_period": dbl, "max_per_day": 1, "is_morning_priority": morn,
                 "teacher_ids": quals[sid]}
                for sid, n, ppw, gf, gt, room, dbl, morn in SUBJECTS]
    classes = []
    cid = 1
    for g in range(1, 9):
        for sec in ("Red", "Blue"):
            classes.append({"id": cid, "name": "Grade %d %s" % (g, sec), "grade": g})
            cid += 1
    return {"days": days, "periods": periods, "break_after": 4, "max_teacher_class_per_day": 2,
            "classes": classes, "subjects": subjects, "teachers": teachers}
