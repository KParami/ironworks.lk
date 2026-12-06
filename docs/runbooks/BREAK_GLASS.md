# Runbook: staff accounts and break-glass (IW-014, ADR-015)

All commands run on the server (or your laptop for local testing) inside `backend/`. Never paste passwords, codes or recovery codes into chat, email, tickets or AI tools.

## 1. Create the first security admin
```
php artisan ironworks:staff-create you@yourcompany.lk --name="Your Name" --role=security_admin
```
- Asks for the password twice at a hidden prompt (min 12 characters, upper + lower case + number).
- Then open the admin host, sign in, and set up the authenticator app **within 3 days**. Save the 10 recovery codes on paper.
- Check: `php artisan tinker --execute="echo App\Domain\Staff\Models\StaffUser::count();"` shows the number of staff accounts.

## 2. Break-glass (emergency) account
- Create one account with `--break-glass --role=super_admin` for emergencies only (e.g. all security admins locked out).
- Password and recovery codes are printed on paper, sealed, kept offline by the owner (OD-06 reviewer knows where).
- Every sign-in writes a **critical** log line `staff.break_glass_login`. From IW-015 it also creates an audit event and alert.
- After every use: owner + reviewer read the log, record why it was used, change the password, re-issue MFA.

## 3. Emergency controls
| Situation | Command | Effect |
|---|---|---|
| Staff member leaves / suspected compromise | `php artisan ironworks:staff suspend email` | Open sessions end on the next click |
| Lost phone | `php artisan ironworks:staff reissue-mfa email` | MFA removed; must enrol again within 3 days |
| Locked after 10 wrong tries | wait 15 min, or `php artisan ironworks:staff unlock email` | |
| Return to work | `php artisan ironworks:staff activate email` | |
| Permanently remove access | `php artisan ironworks:staff disable email` | Account kept for audit history |

## 4. Limits (config/ironworks.php → `staff`)
Idle 30 min · absolute 12 h · step-up code valid 10 min · 10 failures → 15 min lock · 5 tries/min per email+IP.
