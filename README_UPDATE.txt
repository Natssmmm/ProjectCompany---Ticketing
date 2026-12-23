IT ASSET SYSTEM - UPDATE (IT accounts: edit, delete, show password)
====================================================================

1. BACK UP FIRST
   Copy your current C:\xampp\htdocs\voltes_V folder somewhere safe.

2. COPY THE FILES
   Copy ALL .php files from this package into C:\xampp\htdocs\voltes_V\ and overwrite the existing ones.
   Files changed in this update:
     auth.php              - encrypted password copy for Super IT, password helper functions
     manage_users.php      - Super IT: edit, show password, reset, deactivate, delete accounts
     account_settings.php  - saves the encrypted copy when a user changes their password
     landing_page.php      - "Show password" checkbox on the login form

3. SET YOUR SECRET KEY (IMPORTANT)
   Open auth.php and find this line:
     define('PASSWORD_VAULT_KEY', getenv('PASSWORD_VAULT_KEY') ?: 'CHANGE-ME-to-a-long-random-secret-key');
   Replace CHANGE-ME-to-a-long-random-secret-key with your own long random text (at least 32 characters).
   Keep it private. If you change it later, passwords stored before the change can no longer be shown
   and must be reset again.

4. DATABASE (optional)
   The system adds the new columns automatically the first time a page is opened.
   If you want to add them yourself in phpMyAdmin (database: voltes_v), run:

     ALTER TABLE users ADD COLUMN password_enc TEXT NULL;
     ALTER TABLE users ADD COLUMN password_changed_at DATETIME NULL;

   If you get "Duplicate column name", the column already exists. That is fine.

5. ACCOUNTS
   - Existing accounts have no stored copy yet. To make their password viewable, Super IT must
     press "Reset password" once (or the person changes their own password in Account settings).
   - The itadmin password can be reset from the superit account (IT accounts page).
   - Super IT can edit the full name, position, and email of any IT account.
     The username cannot be changed, because tickets use it.
   - Super IT can delete an account. Tickets are kept, but the person can no longer log in.
     Super IT cannot delete their own account, and there must always be at least one active Super IT.

6. PRIVACY NOTE
   Super IT can see staff passwords on the IT accounts page. Tell the staff about this,
   and only Super IT should have the Super IT role.

7. Test after copying
   a. Log in as superit.
   b. Open IT accounts and press "Show password" on an account that was reset recently.
   c. Log in at the landing page using the "Show password" checkbox to check that it works.
