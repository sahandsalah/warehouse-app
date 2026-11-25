# Go-live checklist

Tick each line before the warehouse staff start using the live system.

## Decisions still open (from Phase 0)

- [ ] Domain name chosen, and DNS A record pointing to the server
- [ ] Hosting provider and server chosen (see [DEPLOY.md](DEPLOY.md) for the size)
- [ ] Real unit for each item confirmed. Seeded: 4 cables in **m**, everything else **pcs**. The Manager can change units in Settings.
- [ ] Kurdish (Sorani) wording reviewed by a native speaker: role names, error messages, report titles
      (all in `lang/translations.py`)

## Server

- [ ] [DEPLOY.md](DEPLOY.md) steps 1–10 done
- [ ] `https://` works and `http://` redirects to it (padlock in the browser)
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`
- [ ] `SEED_MANAGER_PASSWORD` removed from `.env` after the first login
- [ ] `php artisan about` shows *Environment: production*, *Debug Mode: OFF*
- [ ] Opening `https://<domain>/.env` shows "not found" (never the file)

## Backups

- [ ] Cron line added, and `php artisan warehouse:backup` run once by hand without errors
- [ ] Next morning: a new file in `/var/backups/warehouse/database`, and "Daily backup made" in the audit log
- [ ] An off-server copy arranged (weekly at least), see [BACKUP.md](BACKUP.md)
- [ ] One test restore done on another machine or database, so you know it works before you need it

## People and data

- [ ] Manager logged in and set their own password
- [ ] A second Manager account created, so a forgotten password never locks everyone out
- [ ] All Inventory Controllers and Auditors created, with the right role and language, each with a starting password given privately
- [ ] Items and teams checked in Settings (names, order, units, inactive ones)
- [ ] If starting from real stock: an **opening import** recorded and approved for what is physically in the
      warehouse, and an **opening export** per team for what each team already holds

## Phone test (each on a real phone, in English and Kurdish)

Use at least one **Android** phone (Chrome) and one **iPhone** (Safari).

- [ ] Log in; "Remember me" keeps you logged in after closing the browser
- [ ] **Install to home screen.** Android: Chrome menu → *Install app* / *Add to Home screen*. iPhone: Safari
      *Share* → *Add to Home Screen*. The teal box icon appears and the app opens full screen.
- [ ] New transaction: "Take photo" opens the **camera** directly; Retake works; the upload bar finishes on mobile data
- [ ] iPhone: a photo taken in HEIC format uploads fine (the app converts it)
- [ ] Kurdish keyboard digits (١٢٣) in a quantity become 123
- [ ] Export above stock shows the red warning and Submit stays disabled
- [ ] Manager: pending counter, approve, reject with a reason; the Controller gets the bell notification
- [ ] Zoom into a receipt photo on the approval screen
- [ ] Stock, team holdings, matrix (swipe sideways), item history
- [ ] Download one report as Excel and one as PDF in Kurdish, and open both on the phone

## Training (15 minutes per group)

- [ ] Controllers: new transaction, draft vs submit, fixing a rejected one
- [ ] Manager: approval queue, reject reasons, Settings (users, items, teams), password resets
- [ ] Auditor: transactions filters, reports, audit log
- [ ] Everyone: never share passwords; log out on shared phones
