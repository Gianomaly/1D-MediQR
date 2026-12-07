\# MediQR



A patient information system for healthcare staff, with QR-code based patient lookup.



> \*\*Status:\*\* work in progress. The top-level pages are a static front-end prototype. Real login and session checks are not wired up yet (see "Known gaps").



\## Project structure



| Folder / file | What it is |

|---|---|

| `index/` | Login page |

| `sign-up/`, `password-reset/`, `biometrics\_login/` | Account and alternate login pages |

| `dashboard/`, `patients/`, `patient\_profile/`, `staff\_profile/` | Main staff screens |

| `qr\_scanner/`, `alerts/`, `admin/` | QR scanning, alerts, and admin screens |

| `logo/` | Brand logo |

| `mediqr\_database.sql` | MySQL schema for the project |

| `studentSample/studentSample/` | PHP sample (login, register, dashboard) that connects to MySQL |



\## Setup



1\. Clone the repo: `git clone https://github.com/Gianomaly/1D-MediQR.git`

2\. Install front-end dependencies (only if you use Tailwind or Flowbite): `npm install`

3\. Create a database and import `mediqr\_database.sql` (phpMyAdmin or the MySQL CLI).

4\. In `studentSample/studentSample/`, copy `config.example.php` to `config.php` and fill in your host, username, password, and database name. `config.php` is in `.gitignore`. \*\*Never commit real passwords.\*\*

5\. Open `index/index.html` in a browser, or upload the project to a PHP-enabled host to use the PHP sample.



\## Known gaps



\- The login form in `index/` links straight to the dashboard without checking credentials.

\- `login\_user.php` queries a `users` table, but `mediqr\_database.sql` defines `staff\_accounts`. These need to be aligned.

\- The page-level `.js` files are currently empty.

\- Dashboard and patient pages are static `.html`, so they cannot check whether a user is logged in.

