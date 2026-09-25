# CBT System — School Deployment Package

This package is the production application that will be installed by the
Windows CBT School Installer. It is designed to run on a Windows server PC
inside a school LAN, with candidate computers connecting through a browser.

## Runtime

- PHP 8.1+ with `mysqli`
- Apache (XAMPP or the bundled runtime used by the installer)
- MySQL/MariaDB
- Windows 10/11 recommended for the school server

## Installation model

The final installer will:

1. Install the required web/database runtime.
2. Copy the CBT application files.
3. Create the CBT database and import `db.sql`.
4. Generate the real `.env` configuration file.
5. Create the first school administrator account.
6. Configure Windows Firewall for the CBT web server.
7. Create a desktop/start-menu shortcut for the school server.
8. Open the CBT system in the browser.

Candidate computers do **not** need PHP, MySQL, Composer, or the source code.
They only need a browser and LAN access to the CBT server.

## Important

- `.env` is intentionally absent from this distribution package. The installer
  creates it so database and SMTP credentials are not shipped as development
  settings.
- `bin/` contains command-line maintenance scripts and is blocked from browser
  access by `.htaccess`.
- `vendor/` is included so the school installation does not need Composer or
  internet access to install PHPMailer.
- `db.sql` is the schema for a fresh installation.
- `bin/upgrade-practice-attempts.php` is retained for upgrading older CBT
  installations that predate the practice-mode attempt changes.

## Password reset email

The CBT can send administrator password-reset emails through SMTP. SMTP is
optional for an offline/LAN installation, but it should be configured if the
school wants self-service password recovery.

## Local network use

The recommended deployment is:

```text
                  SCHOOL LAN
                       |
          +------------+------------+
          |                         |
   CBT SERVER PC              Candidate PCs
   Apache + PHP + DB          Browser only
          |
   CBT application
```

Candidates access the server using its LAN address, for example:

`http://192.168.1.10/cbt`

The actual address will be shown/configured by the installer.
