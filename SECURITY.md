# Security

Please report problems privately through **Security > Report a vulnerability** on the GitHub page of this repo, not in a
public issue. Say what you did, what happened, and the version (`php bin/lite` prints it).

The rules the code follows are in [docs/research/security.md](docs/research/security.md); how they are applied is in
[docs/architecture.md](docs/architecture.md#security). Two things only you can do:

- **Give the LMS its own host name** (learn.example.com). In a sub-path (example.com/lms), any other app on that host name
  can act as a signed-in user, and no setting can prevent it.
- **Keep `data/` and your site folder outside the web root.** `php bin/lite doctor` checks this from the outside.
