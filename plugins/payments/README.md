# Payments

For classes that students pay for day by day. An administrator opens **Payments**, chooses a course, adds the date of the
next class and ticks the students who paid. A slip (photo or PDF, up to 10 MB) can be attached; attaching one ticks the student.

In **Classes > New class** the field **Who can join** then offers:

- **Only students who paid** (first choice), with the payment date that was added last already chosen;
- **All students of the course**.

Only ticked students get a personal Zoom link. Ticking somebody later makes their link, taking the tick away cancels it. A
student who is not ticked cannot see the recording of that class; ticking them after the class opens it. A student who is not ticked sees why they cannot join, and does not count as absent. The choice can be changed on the class page.

Turn it on with `'payments' => []` under `plugins` in `config.php`. It needs the `zoom` plugin.

- A payment date is only a name for the list: it creates no class and nothing happens on that day.
- Ticks do not change course access. A revoked student who is ticked still gets no link until access is given back.
- Slips are in `<data>/slips`, outside the web root, and only administrators can open them. They are not part of `lite backup`,
  which copies the database only.
