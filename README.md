# IT Asset Request Portal

## Local setup

1. Install Python and pip if not already installed.
2. Install dependencies:
   ```bash
   pip install -r requirements.txt
   ```
3. Run the app:
   ```bash
   python app.py
   ```
4. Open http://127.0.0.1:5000

## XAMPP MySQL / MariaDB setup

If you want to use XAMPP instead of the default SQLite database:

1. Start Apache and MySQL in XAMPP Control Panel.
2. Open phpMyAdmin or MySQL terminal.
3. Create a database named `voltes_v`.
4. Set these environment variables before starting the app:
   ```bash
   set DB_HOST=127.0.0.1
   set DB_PORT=3306
   set DB_USER=root
   set DB_PASSWORD=
   set DB_TYPE=mysql
   set MYSQL_DATABASE=voltes_v
   ```
   If you prefer, `DB_NAME` also works as a fallback for the MySQL database name.
5. Start the app again.

The app will create the `users` and `requests` tables automatically.
