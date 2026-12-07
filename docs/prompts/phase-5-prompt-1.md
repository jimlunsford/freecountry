# Phase 5, prompt 1 of 3: the radio net

The build prompt for this step, saved word for word. It already calls the server "the server", so nothing is replaced. The second part of the message, Writing Batch 4 and the two lines approved with decisions 79 and 83, is private writing. It went only to the content repo, so it is not here.

---

# Phase 5, prompt 1: the radio net

Read CLAUDE.md, docs/decisions.md and docs/build-plan.md first. The server is the server.

This message has two parts. Everything above the line that starts "PRIVATE CONTENT BELOW" is this prompt. Save it word for word as docs/prompts/phase-5-prompt-1.md, with the server's hostname replaced by "the server." Everything below that line is Writing Batch 4, which Jim approved on Dec 6, 2026, plus two lines he approved with decisions 79 and 83. It goes only in jimlunsford/freecountry-content. None of it goes in the public repo: not in code, tests, docs, the saved prompt, commit messages or pull request descriptions.

Phase 5 builds the social side in three prompts and a close-out:

1. The radio net (this prompt): Writing Batch 4 saved as content, the net's own screen, posts, replies, reactions, follow and the Following tab, reply alerts, the slur and link filters, the limits, posting after the first briefing, deleting your own posts, and event posts.
2. Profiles, titles and leaderboards: the service-record profile, earned titles and the title picker, Who's been around, and the Weekly and Fastest boards.
3. Safety, Settings and About: report and block, Jim's moderation panel (the reports queue, mute, ban and delete), Settings (event posts, email and password, log out, delete account) and About.
4. The close-out, then v0.5.0.

## Phase 5 decisions (Dec 6, 2026)

Write these into docs/decisions.md and the Phase 5 section of docs/build-plan.md now, so prompts 2 and 3 build to them. Write them as rules, with no content words. Each number goes in a new net section of config/balance.php when the code that uses it is built.

- 68, Phase 4's Left for later list is closed, with nothing to build. The card before each boss isn't a gap: the batch's fifth card was only the fight. The Hunter's three board jobs were settled by decision 60. A hurt player at invasion night can only be an account made before Phase 4's first deploy. Update that list in docs/decisions.md to say so.
- 69, two leaderboards. Weekly ranks XP earned this week and resets Monday at 0400. Fastest ranks the days from enlisting to freeing Columbus, kept for good.
- 70, replies sit one level deep under a post, oldest first. No replies to replies.
- 71, reactions are a small set of radio-style words, approved in Writing Batch 4.
- 72, titles are earned at story milestones and built per town. In Columbus: one for each boss beaten and one for freeing Columbus. Each new town adds its own. A player keeps every title they've earned and picks one to show after their name.
- 73, posts and replies run up to 280 characters. A player sends at most one post or reply every 30 seconds, and 50 a game day, counted together.
- 74, everyone can read, react and follow from the start. Posting and replying open once the player has had Harlan's first briefing, at level 2.
- 75, Jim can mute a player for 24 hours, 7 days or 30 days. A muted player can still read and play but can't post, reply or react. A ban is for good.
- 76, each leaderboard shows the top 25, plus the player's own rank and number when they're not in it.
- 77, Writing Batch 4 is approved. A ban is for the whole game: a banned account can't log in. About doesn't say how the game is built; the README does.
- 78, reply alerts: a number on the Safehouse tab shows new replies under the player's posts. Tapping through shows them, and the number clears once they're seen. No email or push.
- 79, the net carries no links. A post or reply that holds a web address doesn't go out, and the player is told why.
- 80, no editing. To fix a post or reply, the player deletes it and posts again, so a report always shows what was said.
- 81, one reaction per player per post or reply. Tapping another word moves it, so each count is the number of players who reacted.
- 82, Fastest counts game days, 0400 to 0400, with the enlisting day as day 1. Tied players share a rank and are listed in the order they freed Columbus.
- 83, when three different players report a post or reply, everyone else stops seeing it until Jim restores or removes it. Its author is told it's hidden until the moderator looks.
- 84, a ban hides everything the player posted, replied and reacted, at once. Their posts show as removed by the moderator, and all of it stays on Jim's panel as the record. A banned player drops off both leaderboards.
- 85, deleting an account: players stop seeing all of it at once, and the player drops off both leaderboards. Posts or replies that were reported or hidden stay on Jim's panel as the record. Everything else is deleted.
- 86, the net has its own screen. A Radio net button near the top of the Safehouse opens it and shows the same reply number as the tab. The Bonumark line moves from the Safehouse to the bottom of the net's screen. The Safehouse keeps its stash, board, second winds, Harlan's corner and intel.

Add one line to the Launch work in docs/build-plan.md: the Privacy page says reported posts are kept after a ban or a deleted account (decision 85).

## 1. The content repo

Branch and pull request in jimlunsford/freecountry-content.

- Follow docs/content-format.md. Copy the approved lines exactly. Don't edit, add or improve them.
- Not content: the "Where" labels, the "Earned by" column and the "Notes for the build." They tell the build where each line goes.
- The batch holds:
  - three reactions, in order;
  - three titles, each a name and a card line;
  - event post lines: level up, Bakalar beaten, and City Hall beaten with Columbus freed, as one post;
  - the net's lines, including the two approved with decisions 79 and 83;
  - six report reasons, in order, and the report and block lines;
  - the mute and ban lines;
  - the leaderboard lines;
  - the profile lines;
  - the Settings lines;
  - About.
- Ids are plain lowercase and never copy a content word: reactions ack, cheer and support, in that order; titles bakalar, city-hall and columbus, named by what earns them; event posts level-up, bakalar-beaten and columbus-freed; report reasons hate, harassment, sexual, personal-info, spam and other. Suggested files: dialogue/radio-net.json, reactions.json, titles.json, event-posts.json, reports.json, moderation.json, leaderboards.json, profile.json, settings.json and about.json. Use these unless the format argues for others, and say why.
- Use the folders that already fit. Where the format doesn't hold something yet, like a list that shows all its lines in order (the report reasons), a title's name with its card line, or the new placeholders, make the smallest change that holds it. Call it content format 5. Update docs/content-format.md, bin/content-check and its tests, and content-sample/ to match. Record the change in docs/decisions.md.
- New placeholders, each allowed only in its own lists:
  - event posts: `{name}`, and `{level}` in level up;
  - the block lines: `{name}`;
  - the mute line: `{date}`, `{time}` and `{reason}`;
  - your rank: `{rank}`, `{total}` and `{value}`;
  - the profile lines: `{name}`, `{title}`, `{level}`, `{background}`, `{date}`, `{wins}`, `{losses}` and `{days}`, each only in its own line;
  - About's version line: `{version}`.
  Every other new list gets none.
- A player's name is player-made. Fill a placeholder once and never read the result for placeholders again, so a name with braces in it shows as written. It's escaped like all output.
- bin/content-check must pass on the content repo.

## 2. The game logic, in the public repo

Branch and pull request in jimlunsford/freecountry. No content words in it.

- Record by id, in a new config file for the net: the three reactions in order; the three titles, each with what earns it (the Bakalar win, the City Hall win, freeing Columbus) and its town, Columbus, so later towns add their own (decision 72); the three event post kinds and what posts each; and the six report reasons in order.
- Add the smallest stand-in logic that lets bin/content-check match the ids, and say what prompts 2 and 3 replace.
- content-sample/ gets a placeholder for every new id and list. A test checks that the logic and content-sample/ name the same ids.

## 3. The net's screen

- The net has its own screen (decision 86), at /net, behind the night gate like every game screen.
- The Safehouse gets a Radio net button under its status strip. It shows the reply number when there is one (section 6). The rest of the Safehouse stays as it is.
- The screen is a scene card on scene-safehouse art, the same room (docs/design.md). The tab bar marks Safehouse as current.
- In code, call it the net. templates/partials/feed.php is already the art frame, so nothing of the net is named feed.
- Top to bottom: the art; new replies, when there are any (section 6); the write box with Send, or the before-briefing line in its place; the All and Following tabs, All first; the posts, newest first, a page at a time, with a link to older posts; the Bonumark line, small and muted.
- The empty lines come from the content: All with nothing posted, and Following with no one followed.
- It works without JavaScript. Every action is a form that posts, then redirects back. Tabs and paging are links. Post text is at the story size, at least 16 px. Tap targets at least 44 px.

## 4. Posts and replies

- A post shows the player's name, linked to their page (section 7); when it went out, on the 24-hour clock in game time, with the date when it isn't today; the text; the three reactions with their counts; and how many replies, linked to the post's own page.
- An event post shows the same way, marked as from the game.
- A post's own page shows the post, its replies oldest first, one level deep (decision 70), and a reply box. A reply has no reply box of its own.
- Plain text only. Line breaks are kept. Nothing else is formatted: no Markdown, no HTML.
- Up to 280 characters after trimming, counted the way a person counts them. An empty post is refused.
- Before a post or reply goes out it passes, in this order: the first-briefing gate, the length, the slur filter, the link filter, then the two limits. Each refusal shows its line from the content. The text stays in the box, so nothing typed is lost. A refused post doesn't count toward the limits.
- **The first-briefing gate** (decision 74): posting and replying open once the player has had briefing 1, which comes at level 2. Until then the write box and every reply box show the before-briefing line instead, and the server refuses a post or reply. Reading, reactions and follows are open from the start.
- **The slur filter**: filters/slurs.json, with the same matching player names use.
- **The link filter** (decision 79): anything that reads as a web address. A scheme (http:, https: and the like), "www.", or a word, a dot and a top-level domain from a list in config. Keep false catches rare. Test ordinary lines that must go out, like "Columbus, Ind.", "St. Louis", "e.g.", "U.S.", "1.5 miles" and "Mr. Kessler said so."
- **The limits** (decision 73): one post or reply every 30 seconds, and 50 a game day from 0400, counted together, on the server. Deleted posts still count.
- A double tap or a resent form sends once. Give each write form a one-time id, the way game forms carry a serial.
- **Deleting your own** (decision 80): a Delete button on your own posts and replies, then a confirm screen, never a JavaScript dialog. A deleted post or reply shows the deleted line in its place. A deleted post keeps its replies under it. Its reactions go. No editing anywhere.
- The net never locks or changes the player's game day. Out until 0400, an open fight, event or run: none of them close the net.

## 5. Reactions and follows

- Each post and reply shows the three reactions in order, with a count beside each (decisions 71 and 81). One tap adds yours. A second tap on the same word takes it back. A tap on another word moves it. One per player per post or reply. Each tap is a form. The button says whether it's yours with a visible mark and aria-pressed, never color alone. A deleted post or reply takes no reactions.
- Follow is one-way, with no approval. A player follows from another player's page (section 7), with Follow and Following from the profile lines. Tapping Following unfollows. Nobody follows themselves.
- The Following tab lists posts by the players you follow, event posts included, newest first.

## 6. Reply alerts (decision 78)

- New replies are replies by other players under your posts since you last saw them. Your own replies don't count, and neither do reactions or follows.
- The number shows on the Safehouse tab and on the Radio net button, as a number with words for screen readers, so color is never the only signal.
- When there are new replies, the net shows them first, above the write box: each post with new replies, how many, linked to its page. Opening the net marks them seen and the number clears.
- The count is one indexed query on any page with the tab bar.
- No email and no push.

## 7. A player's page

- Tapping a name on the net opens that player's page.
- For now it holds the name, Follow or Following, and the player's posts, newest first, a page at a time. Your own page has no Follow button.
- Prompt 2 builds it into the full service record from the profile lines.

## 8. Event posts

- The game posts for the player:
  - a level-up, when a win crosses a level mark: one post with the new level, the same level the banner shows. A win that crosses two marks posts once, with the higher level;
  - the Bakalar win;
  - the City Hall win, which frees Columbus: one post for both.
- Each picks a line at random from its list. Say how you store it.
- Each is written inside the transaction that earns it, with the net last in the lock order: the day, the patrol, the run, the story, the board, then the net. It posts once. A reload, a replay, a dev tool or invasion night posts nothing.
- Event posts are on for every player. Store the setting now, on by default. Prompt 3 puts the switch in Settings. A player with it off gets no event posts.
- Event posts don't count toward the player's limits, and they post before the first briefing too.
- They take reactions and replies like any post. Replies under them count toward their player's reply alerts.
- Nothing that happened before this deploys gets an event post.

## 9. Borrowed from Bonumark Stream

- Read the current Bonumark Stream source at github.com/jimlunsford/bonumarkstream, on main. Jim owns both codebases.
- Copy in the pieces that fit, rewritten for the game: post and reply storage, timeline paging, the profile timeline and output escaping. The report tools come in prompt 3.
- Each copied piece gets the comment CLAUDE.md asks for: the source file and version. List them in docs/decisions.md.
- Nothing is shared at run time: no shared code, database or login.

## 10. Prompts 2 and 3 build on this

Build the net so they slot in without rework: a post or reply that's hidden pending a report, or removed by the moderator, a blocked player's posts left out of a player's lists, and a muted player refused like the gate. Don't build them now. Say what you left room for.

## 11. Dev tools

Development only and admins only, every use logged, as now:

- Post or reply as any player, so Jim can test replies, reactions, follows and alerts on one phone.
- Make an event post of any kind for any player.
- Clear a player's 30-second wait and the day's count.
- Fill the net with a named number of test posts across players, for paging.
- Clear the net.

## 12. The database

- New tables for posts and replies, reactions, follows, what each player has seen of their replies, and each player's event posts setting. Indexes for the newest-first pages, a post's replies, a player's posts, the Following tab and the reply count.
- The release before never reads them and keeps working after a rollback.
- Deleting a player (bin/player delete) deletes their reactions, their follows both ways and their seen marks, and counts them. Their posts and replies become the deleted line, with their words and their name gone, so other players' replies keep their place. Prompt 3 changes this for reported or hidden posts (decision 85).

## 13. The docs

- CLAUDE.md: Phase 5 in progress, the project map for the new code, and how the net works.
- docs/design.md: the net's screen and its parts, the Radio net button, the number on the tab, and the Bonumark line's new place (decision 86). Any new color pairing goes in `Palette` and its tests.
- docs/content-format.md: format 5.
- docs/decisions.md: the decisions above, the closed Left for later list, what this prompt built, the borrowed pieces, the interface words in code and the screenshots.

## Tests

- The content check for every new list and placeholder, and the ids test.
- The gate: refused before briefing 1, open after.
- The length, the slur filter, the link filter and the ordinary lines it lets through.
- The limits: 30 seconds, 50 a game day from 0400, counted together. A refused post doesn't count. A deleted one does.
- A double tap or a resent form sends once.
- Replies one level deep, oldest first. No reply to a reply.
- Reactions: add, take back, move, one per player per post or reply, the counts.
- Follow and unfollow, never yourself. Following lists only followed players' posts.
- Reply alerts: the count, your own replies don't count, new replies show first, and the number clears once seen.
- Delete: only your own, the deleted line, replies kept, reactions gone.
- Event posts: a level-up once, two marks once, the Bakalar win, the City Hall win once. Nothing on a reload, a replay, a dev tool or invasion night, or with the setting off. No limits.
- Player text escaped everywhere. CSRF on every form.
- bin/player delete.
- The dev tools exist only in development.
- bin/simulate still passes. No balance number changes.

## Done when

- Jim, on a new test account before his first briefing, reads the net, sees the before-briefing line, reacts and follows. After his first briefing he posts.
- With the dev tools, another player replies to his post. He sees the number on the Safehouse tab and the Radio net button, opens the net, sees the new reply first, and the number clears.
- He tries a post over 280 characters, one with a filtered word, one with a link and two inside 30 seconds, and gets each line.
- He follows a player and sees their posts on Following. He deletes a post and sees the deleted line.
- He sees an event post from a real level-up and from the dev tool.
- composer check passes. bin/content-check passes on content-sample/ and on the content repo. The code still runs on content-sample/ alone.

## Report

- What changed in each repo, and the merge order (the content pull request first).
- The content format 5 changes.
- The Bonumark pieces borrowed, with file and version.
- The net's numbers in config/balance.php.
- How the link filter decides, with the ordinary lines it lets through.
- What you left room for, for prompts 2 and 3.
- Any config key to add on the server before deploying.
- Any sudo command, one at a time.
- How Jim tests it after `sudo freecountry-deploy dev`.
- Any line a screen needed that the content doesn't have.
- Anything in the batch that didn't fit, listed for Jim to decide.
- What's next: Phase 5, prompt 2.
