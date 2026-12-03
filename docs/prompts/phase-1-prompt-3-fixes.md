# Phase 1, prompt 3: fixes after the release check

The prompt Jim sent after the v0.1.0 release check, saved word for word.

---

Yes to the confirm-link fix. One pull request from main, with three things:
1. Confirm links: keep a used link on record until it would have expired. Opening or pressing it again shows "Your email is already confirmed. Log in." with a Log in button, not "Link expired". A link that never existed or has truly expired still says it expired. Never log anyone in from a link. Test both paths.
2. A command to delete a player: bin/player delete <email>, run as the game's run user, like bin/invite. It shows who it found and asks for confirmation, then removes the player and everything tied to them (tokens, throttle and rate-limit rows, anything else keyed to them) in one transaction. Log the deletion without the email address. Test it. Then use it on dev to delete the two test players, Check4689 and Check3464, and confirm they're gone.
3. The build plan's launch work gains: review the email service for account emails (Brevo's tracking and Unsubscribe header), tighten DMARC past p=none, and add Google's DKIM for freecountrygame.com.
Deploy the branch to dev, check it, report, and wait for my review before merging.
