IT ASSET SYSTEM - UPDATE (tickets, tracking, position, accounts, nav fix)
=========================================================================

COPY all .php files into the project folder (C:\xampp\htdocs\voltes_V\), overwriting the existing ones. BACK UP the old files first.
No SQL needs to be run: the system creates the tables/columns automatically on first open.

NEW FILES
  auth.php, ui.php, ticket_lib.php          - login/roles, layout, ticket logic
  tickets.php                               - ticketing query (search + filters + CSV)
  ticket_new.php, ticket_view.php           - create / update a ticket
  ticket_track.php                          - tracking query (ticket no / name / asset)
  account_settings.php                      - profile + change password
  manage_users.php                          - Super IT: create IT staff accounts
  notify.php, notify_config.php + viber_webhook.php, set_viber_webhook.php, check_assets.php
                                            - WhatsApp/Viber (from the previous part)

CHANGED FILES (copies of your originals + small changes)
  config.php               - employee_position, notify hooks, default admin role = super_it
  accountability.php / _view.php / _list.php  - Position field
  monitoring_index.php     - login required, Tickets in sidebar + Maintenance, Position field,
                             correct redirect after save (monitoring dashboard, not index.php)
  index.php                - ITAMM button -> monitoring_index.php (no longer on the intro page)
  landing_page.php         - login uses the users table (IT accounts)
  it_dashboard.php         - links to Tickets / Account / IT Accounts / Logout
  transmittal.php, transmittal_list.php - Back -> monitoring dashboard
  logout.php               - was broken (no logoutUser), now working

FIRST USE
  1. Log in at landing_page.php with  itadmin / Admin123!  (this is the Super IT account).
     CHANGE the password right away in Account settings.
  2. Under "IT Accounts", create an account for each IT staff member. The password is temporary; they change it on first login.
  3. Once everyone has their own account, set LEGACY_IT_LOGIN to false in auth.php so the shared "IT" login stops working.
