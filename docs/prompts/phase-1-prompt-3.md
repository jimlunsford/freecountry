# Phase 1, prompt 3 of 3: accounts

The build prompt for this step, saved word for word. It names no server hostname, so nothing was
replaced.

---

You're building accounts for Free Country. This is Phase 1, prompt 3 of 3: the landing page, invite-only sign-up, email through Brevo, login, staying logged in and password reset. Read CLAUDE.md and docs/server.md first. Their rules apply.

## Where things stand
- dev.freecountrygame.com runs main in development mode, open to the public and to search engines. Jim deploys with: sudo freecountry-deploy dev
- freecountrygame.com shows the static holding page. Leave it alone.
- The database has only the migrations table. No accounts exist yet.

## What this prompt delivers
1. The landing page as the dev site's front page.
2. Invite-only sign-up with email verification.
3. Login by email, staying logged in for 30 days, and logout.
4. Password reset by email.
5. Invite codes and Jim's admin flag, made from the command line.
6. Email through Brevo's SMTP relay.
7. A placeholder screen for logged-in players until Phase 2 builds the town.
8. Prompt 2's leftover doc updates.

## The landing page
A short scroll, top to bottom, in the tactical HUD look:
1. The top screen: full-screen poster art (a placeholder SVG for now, loaded by name), the title FREE COUNTRY, the line "They took Columbus. Take it back." and two buttons, Enlist and Log in.
2. Three beats, each a short heading and one line:
   - Patrol every day. One turn a day. Pick your risk, head out, bring back what you can carry.
   - Free your town. Columbus is held. Fight from the streets to the airport to City Hall.
   - Fight with the resistance. Report to the safehouse. Nobody frees a town alone.
3. A radio intercept from the occupation. The line is story content, so it lives in the private content repo, with a placeholder in content-sample. Put this line in the content repo: "INTERCEPT // CITY HALL // 0400. Citizens of Columbus. The curfew holds. The resistance is a rumor. Report rumors."
4. A second Enlist button.
5. The footer: "© Phoenix 2:33 LLC" linking to https://phoenix233.com, then Terms, Privacy and About, "Ages 13 and up" and "Free. Plays in your browser."
Enlist leads to sign-up, which asks for an invite code first and says plainly that the game is invite-only while it's being built.
Terms, Privacy and About are plain pages, not legal documents:
- About: what the game is and who makes it: a Phoenix 2:33 LLC game by Jim Lunsford, linking to https://jimlunsford.com. The Bonumark Stream line waits until the feed exists in Phase 5.
- Terms and Privacy: say plainly that the game is in development, sign-up is invite-only, and the full Terms and Privacy Policy come before public sign-up opens. The Privacy page lists, in plain words, what the game stores about testers (email, player name, birth month and year, background, and login times and IP addresses for security) and that email goes through Brevo. No legal language.

## Sign-up
In order: invite code, then email and password, then player name, then age, then background.
- Invite code: single-use, random, expires after 30 days. A used or expired code gets a plain refusal. A code is spent only when an account is actually created.
- Email: one account per email, compared without regard to capitals. Never reveal whether an email already has an account: show the same "check your email" result either way. If the email is taken, send its owner a short note that someone tried to sign up with their address, with links to log in or reset the password.
- Password: at least 12 characters, any characters including spaces, no mixed-character rules. Refuse common passwords from a local list, and passwords found in breaches using the Pwned Passwords range API (only the first five characters of the hash leave the server). If that API can't be reached, fall back to the local list and log it. Paste is allowed. Add a show-password button. Hash with password_hash.
- Player name: 3 to 20 characters after trimming the ends. Letters, numbers, spaces and special characters are allowed. No invisible or control characters. Unique regardless of capitals. Checked against the slur filter list. Reserved names are refused; the list lives in the private content repo (staff words like admin and moderator, plus the story's character names), and content-sample carries a few placeholders. Players log in by email, so the name is for display only.
- Age: ask for birth month and year with a neutral question that doesn't hint at the right answer. Under 13: stop, store nothing, show a plain message, and don't let the same browser simply try again. Store only the birth month and year.
- Background: permanent, picked from seven, each with its line:
  - Mechanic: better trades at the scavenger.
  - Nurse: heals more at the aid station.
  - Hunter: finds more supplies on patrol.
  - Cop: spots ambushes more often on patrol.
  - Veteran: hits a little harder in fights.
  - Farmer: a little more health.
  - Firefighter: takes a little less damage.
  Store the choice. The bonuses themselves come in later phases.
- Then a verification email. The account can't log in until the email is verified. Links expire after 24 hours, work once and are stored hashed. Add a resend button with a rate limit.

## Login and staying logged in
- Log in with email and password. Throttle by IP and by account with growing delays, with no hard lockout. That's the Bonumark Stream pattern; if you borrow its code, tag it as CLAUDE.md says.
- New session ID at login.
- Stay logged in for 30 days on that device, renewed on every visit: a remember-me token in its own Secure, HttpOnly cookie, stored hashed in the database (selector and validator), replaced every time it's used. If an old token is used again, treat it as stolen and end every token for that account.
- Logout ends that device's session and token. Changing or resetting the password ends every session and token for the account.
- PHP session files are cleaned after 7 days unused, so the token, not the session, carries the 30 days.

## Password reset
- Ask for the email. Show the same message whether or not the account exists.
- The link works once, expires after one hour and is stored hashed. Rate-limit requests.
- The new password follows the sign-up rules. Then every session and token ends, and the player gets an email saying the password changed.

## Email through Brevo
- Send over Brevo's SMTP relay with a well-known PHP mail library through Composer. Pick it and say why.
- From: Free Country <noreply@freecountrygame.com>
- Plain text plus a simple HTML version in the game's look. Short and clear. No tracking pixels.
- The SMTP login and key live only in the server's config file. Jim types the key into a script you write that reads it without showing it on screen, writes it into the config and never prints it.
- Add a setting that writes emails to the log instead of sending them, for tests and local runs.
- On dev, prove it works by sending Jim real emails.

## Invite codes and the admin flag
- Command-line scripts, run on the server as the game's run user through sudo: create one or more invite codes, and list codes with their status.
- Jim signs up like anyone else, with an invite code. Another command marks an account as admin. Admin does nothing yet; Phase 2's dev-only test tools will need it.
- Give Jim the exact commands.

## After login
A placeholder screen in the scene card layout, with the tab bar: the player's name and background, a line saying the town opens in the next phase, and a Log out button.

## Database
New migrations for players, invite codes, verification tokens, reset tokens, remember-me tokens and login throttling. Every migration keeps working with the previous release's code. Store times in UTC and show them in the game's time zone in 24-hour time.

## Tests
Cover every rule above, including:
- invite code use and expiry
- duplicate emails with no enumeration
- the password rules and the breach-check fallback
- the name rules
- the under-13 path storing nothing
- verification and reset links expiring and working only once
- remember-me rotation and stolen-token detection
- logout and password changes ending tokens
- throttling
Test emails through the log setting.

## Server work
- Brevo: Jim has added freecountrygame.com as a sender domain with its DNS records, and he has a dedicated SMTP key for the game. If Brevo doesn't show the domain as verified, tell Jim and wait.
- Config changes go through a script Jim runs with sudo, one command at a time. Show him the script first. Back up the config before changing it.
- Any nginx rate limits go only in the game's own nginx files. Test with nginx -t, reload (never restart), and confirm two other sites answer 200 afterward.
- Deploy the PR branch to dev with sudo freecountry-deploy dev --ref <branch> so Jim can test. Main gets deployed after the merge.

## Prompt 2's leftover doc updates
In this PR:
- docs/decisions.md: Composer was installed with needrestart in list mode, so no services restarted. The deploy keys were added in GitHub's web page because the API was refused. The pre-migration dumps and the deploy keys stay out of the nightly backup on purpose.
- docs/server.md: say the same about the dumps and keys.
- docs/build-plan.md: mark the dev site line done.

## Report
1. What's live on dev, with the URLs.
2. How Jim tests it, step by step, starting with making his own invite code and account.
3. Decisions you made, and why.
4. The PR link and the CI result.
5. The sudo commands Jim ran.
6. Anything left for Jim.
7. Open questions.

Also:
- Brevo is ready: freecountrygame.com is authenticated and the sender "Free Country <noreply@freecountrygame.com>" is verified. Skip the wait-for-verification step.
- Every game email sets Reply-To: support@freecountrygame.com.
- The Privacy and About pages give support@freecountrygame.com as the contact address.
