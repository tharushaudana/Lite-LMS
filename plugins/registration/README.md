# Registration

A public form at `/register`. A request waits in Students > Requests until an organiser presses **Create account**. That
makes the account, gives access to the chosen course and shows a WhatsApp message with the sign-in details. When the
number already has an account, the button is **Give access** and the password stays as it is.

```php
'registration' => [
    'courses' => ['MATH-10', 'ART-1'],   // codes, in this order; hidden courses are left out; none = form closed
    'multiple' => false,                 // true: more than one course per request
    'lang' => 'si',                      // first language of the form; '' = language of the site
],
```

Everything can also be changed under System > Settings. `/register?lang=si` opens the form in one language.

- **Texts:** `registration.intro`, `registration.notice` (for example fees) and `registration.agreement` (one point per
  line) can be replaced per language in `<site>/lang/<lang>.php`. A line under a course is
  `registration.about.<COURSE CODE>`.
- **Privacy:** the visitor sees the same answer whether the number is new, waiting or has an account. Addresses are not
  stored; the limits (30 an hour per address, 3 a day per number, 300 a day in total) use hashed counters.
- **One number, one waiting request.** A second form with the same number only adds a line for the organiser.
- Deleting a student deletes their requests, so the number can register again.
