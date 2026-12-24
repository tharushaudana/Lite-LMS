<?php
// Administrators see English; what a student sees is also in si.php.
return [
    'nav' => 'Payments', 'intro' => 'Choose a course, then tick who paid for the next class.', 'no_course' => 'Add a course first.',
    'latest' => '{day}: {n} paid', 'no_date' => 'no date yet', 'n_paid' => '{n} paid',
    'next_day' => 'Next class date', 'add_date' => 'Add date', 'day_hint' => 'Only a name for your list. It does not create a class.', 'dates' => 'Dates', 'newest' => 'Latest',
    'none' => 'No dates yet. Add the date of the next class, then tick the students who paid.', 'bad_day' => 'Choose a date.',
    'date_added' => 'Date added. Tap a student who paid.', 'date_exists' => 'This date was already there.', 'date_deleted' => 'Date deleted.',
    'date_used' => 'A planned class uses this date. Cancel that class or change who can join it first.',
    'delete_date' => 'Delete date', 'ask_delete' => 'Delete {day}? All its payment ticks and slips are deleted. This cannot be undone.',

    'of_paid' => 'of {n} paid', 'find' => 'Name, ID or phone', 'show' => 'Show', 'all' => 'Everyone', 'paid' => 'Paid', 'unpaid' => 'Not paid', 'nobody' => 'No student matches.',
    'no_students' => 'No students in this course yet.', 'no_access' => 'No course access: gets no link',
    'failed' => 'Not saved. Check your connection and try again.',
    'undo' => 'Mark as not paid', 'ask_undo' => '{name} loses the link and the recording of a class that is only for paid students. An attached slip stays.',
    'used_by' => 'Class for these students:', 'used_help' => 'When you tick somebody now, their link is made by itself.', 'next_step' => 'When you create a class for students who paid, the latest date is already chosen.', 'new_class' => 'New class',

    'slip' => 'Slip', 'attach' => 'Attach slip', 'attach_for' => 'Attach slip for {name}', 'open_slip' => 'Slip of {name}', 'replace' => 'Replace slip', 'remove' => 'Remove slip',
    'open_pdf' => 'Open PDF', 'slip_empty' => 'No slip attached.', 'slip_hint' => 'Photo or PDF. It also marks the student as paid.', 'slip_none' => 'Choose a slip first.',
    'slip_type' => 'Choose a JPG, PNG or WebP picture, or a PDF.', 'slip_big' => 'This file is too big. The limit is {mb} MB.', 'ask_remove' => 'The slip file is deleted. The payment tick stays.', 'slip_removed' => 'Slip removed.',

    'who' => 'Who can join', 'who_paid' => 'Only students who paid', 'who_all' => 'All students of the course', 'for_day' => 'Paid for', 'for_hint' => 'Only students ticked for this date get a link. Somebody you tick later gets one too. The recording is only for them as well.',
    'need_date' => 'There is no payment date for {course} yet. Add one in Payments, or choose all students.', 'go_add' => 'Add a date', 'label' => 'Paid for {day}',
    'not_marked' => 'This class is only for students who paid, and your payment is not marked yet. If you have paid, send the slip to your class organiser.',

    'log.date' => 'Payment date added', 'log.date_deleted' => 'Payment date deleted', 'log.paid' => 'Marked as paid', 'log.unpaid' => 'Marked as not paid', 'log.slip_removed' => 'Payment slip removed',
];
