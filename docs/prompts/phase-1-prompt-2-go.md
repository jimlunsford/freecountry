# Phase 1, prompt 2: the go

Jim's reply after he reviewed the plan for prompt 2, saved word for word. The one change: the server's
user names are replaced by "the run user" and "the deploy user".

---

Plan reviewed. Go, with these answers and conditions.

Answers
1. Yes: open the pull request first, deploy the PR branch to dev, then deploy main after the merge.
2. Merging: when Jim says the review passed, you merge with a merge commit pinned to the reviewed commit. The rule change in this PR applies to this PR too.
3. Deploy keys: add both through the GitHub API, read-only on both repos. Show Jim the public halves and confirm read-only in your report.
4. IPv6: out of scope. No AAAA records for the game. Jim handles it separately.
Two users (the run user and the deploy user): approved.

Conditions
- Before any reload, test the config: nginx -t for nginx, php-fpm8.3 -t for the pool. Reload, never restart. If a test fails, restore the backed-up file and stop.
- Add new files only. Don't edit any other site's files or any shared config (nginx.conf, shared PHP ini files, shared snippets). If something shared has to change, stop and ask.
- After every reload, check that two other sites still answer with 200, and name them.
- The forced-error button stays, but it's off by default behind a config setting. Turn it on for the test, turn it off again, and show it's gone when it's off.
- The sudo -n check was harmless. Noted. No sudo from here on.
