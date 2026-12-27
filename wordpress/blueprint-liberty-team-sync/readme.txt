=== Blueprint Liberty Team Sync ===
Version: 0.19.0

Copies the Team-America GitHub roster (members/ folder) into the private BuddyPress "Team America" group each night (3:17 AM site time).

* GitHub is the source of truth. Change membership there; the site follows.
* Members are matched by the private "GitHub username" profile field (My Districts, "Only Me").
* Group admins are never removed. If the roster would put the team over 13 seats, no one is added and the log says so.
* If GitHub can't be read or the roster comes back empty, nothing changes.
* Logs keep counts only, under Tools > Team Sync, with a Run now button.

Install: Plugins > Add New > Upload Plugin > choose blueprint-liberty-team-sync.zip > Install > Activate.

0.1.1: Pre-fills the personal message on Profile > Invitations > Send Invites (only when the box is empty; editable).

0.2.0: National team registry.
* Reads approved team files from GitHub (teams/<slug>.json). A merged pull request is the approval; the site then creates that team's private group by itself and copies its members each night.
* [blts_registry] shortcode: every team's name, level, place, goal and seat count. Signed-in members also see call signs, each member's onboarding steps, the GitHub work log (newest 10) and a map of members by county. The public sees counts only.
* On a team's own group page (members only): its onboarding, work log, team map, and similar teams (shared topic tag, or same level and place) with their newest 5 activities.
* Adds a private "County, State" box to My Districts. The map pins at county centers only, never closer.
* Read-only: only site admins can invite to groups or see join buttons; membership comes from GitHub. Tools > Team Sync warns if Activity or Messages is turned on.
* Activity refreshes hourly from each team's data/activity.json (built by the team-card bot). GitHub usernames become call signs only on the site, only for signed-in members.
* Map shapes: us-atlas 3 (U.S. Census cartographic boundaries), bundled; no outside map service is called.

0.2.1: "Refresh from GitHub" button under each team's activity (signed-in members; once a minute per team). Reads the activity file fresh from the GitHub API, then clears that page's SiteGround cache. GitHub's automatic bot now shows as "Team bot."

0.3.0: Moved to RuntimeRepublic/Team-Registry. Includes 0.2.1.
* Reads one feed, data/registry.json, built hourly by the Team-Registry bot (team files, Our Story, calendar, current and future state, Discussions ideas, each team's activity).
* Team page (members only): goal, days left, Our Story behind a click-to-open arrow, and an icon bar: Status (now-vs-target bars and current/future flow), Members (onboarding and map), Action, Ideas, News, Calendar, Log.
* Each panel has a copy box with a one-line AI prompt (breadcrumb): paste it into your AI, do the work on GitHub, come back and click Refresh from GitHub.
* Registry page: each team's Our Story and current/future state for everyone; call signs and activity for signed-in members.
* Refresh from GitHub re-reads both the registry and the team's own activity file.

0.3.1: The Members by county map on the registry page shows to everyone. Visitors see counts per county; signed-in members also see call signs. Team page buttons keep their navy and gold over the theme style.
0.3.1 (also): Map pickers: Country > State / province > County / parish (only places with members are listed; Country starts with United States). State and County views zoom to places that have members and draw county (parish) lines; pins scale with the zoom. Map shapes now include states and counties (us-atlas, Census), simplified.

0.4.0: District layers on the map. A Districts dropdown (U.S. House, State Senate, State House, School district) draws official Census district lines for the chosen state, numbers each district, and shades districts with members, labeled with member counts from the private My Districts boxes. Visitors see counts; signed-in members see call signs. District files are built monthly by the Build district maps workflow and cached on the site for 12 hours.

0.4.1: Works with the renamed My Districts boxes ("State Senate district", "State House / Assembly district", "School district") and the old Kansas names.

0.4.2: A missing district map is checked again after 10 minutes (not 12 hours), and Tools > Team Sync > Run now clears cached district maps.

0.5.0: Map zoom and pan: + / - / Reset buttons, mouse-wheel zoom at the pointer, drag to pan, and two-finger pinch on phones (one finger still scrolls the page). Pins shrink and fade while a district layer is on, so district labels stay readable.

0.6.0: Taxing districts. In a county with taxing data (Sedgwick County, KS first), the Districts dropdown adds Taxing layers (city, school, fire, library, township, cemetery, drainage, watershed, improvement and more), each labeled with its mill levy. Click any spot to see every government taxing it and the total mills, from the County Clerk levy sheet.

0.7.0: The map loads district and taxing layers only when someone picks one, from this site (/wp-json/blts/v1/layer), so the registry page drops from about 1.6 MB to about 125 KB. Visitors still never reach an outside map service.

0.8.0: Streets from Census TIGER/Line roads (Sedgwick County first). Main roads appear when a county is in view; every street appears when zoomed in closer, loaded a tile at a time. Street names show on hover; a Streets checkbox turns them off. Member pins hide when zoomed in past county level, so a pin is never read as a street address.

0.9.0: Lots. Parcel lines from the county public parcel map (Sedgwick County first) appear when zoomed in to neighborhood level, loaded a tile at a time. Hover shows the parcel number (PIN) and acres only, no owner names; a note links to the County property tax site to look a PIN up. A Lots checkbox turns them off. The map can now zoom in further.

0.10.0: My Map tab on each member's own profile (only they see it). The member taps their home once; the point is saved only in that browser and never sent to the site. Optional: keep a rough 1 km square on the site so other devices open on the same neighborhood (delete any time). Buttons: Set my home, My home, Who taxes my home (worked out on the device), Forget. Teammates show at county level only.

0.11.0: Icon header: Plan, Learn, Map, Teams, Act and Me (Me shows Log in / Join, or Profile, My Map, My Districts, Invite and Log out). Items come from the "Icon Menu" in Appearance > Menus. Plan opens as a flat two-column panel. On phones the icons become a bottom bar. Tools > Team Sync: Off / Preview (admins only) / On. When shown it replaces the Elementor header (and its top bar).

0.12.0: My Map address finder. Type a street address and press Find; the site asks the U.S. Census Bureau Geocoder, returns up to 5 matches, and the map moves to the chosen one. Tap to fine-tune, then Save. The address is never stored or logged; only the point is saved in the browser. Up to 60 lookups per member per hour.

0.12.1: Find and My home zoom to the house with about 5 acres in view (a 142 m square, the short side of the map). Zoom-in limit lowered so the + button can get that close too.

0.12.2: Address finder. Uses the Census geographies lookup so each match carries its county. If only a street is typed, it retries with the state from the member's private County, State box and keeps only matches in their county. Matches in the member's county are listed first. A clearer "add your city and state, or ZIP" message.

0.12.3: Lookup limit raised from 20 to 60 per member per hour, and the counter renamed so everyone starts fresh on install.

0.13.0: Lots (parcel lines) and the street-address Find box are turned off (James, 2026-12-25). Two switches at the top of the plugin, BLTS_SHOW_LOTS and BLTS_ADDRESS_FIND, bring them back. The geocode route is not registered while Find is off. Set my home (tap), My home (5-acre zoom), Who taxes my home, streets, districts and taxing layers stay.

0.14.0: Required 5-digit ZIP code (Only Me) on the sign-up form (Base profile group). Members without one see "Add your ZIP code (required)" under Me. My Map Find is back on: type only the street; the site adds the ZIP from the profile. Fixed: a 5-digit house number (like 11825) was mistaken for a ZIP. Lots stay off until the layer toggles.

0.14.1: Profile edit boxes are navy with gold labels and light help text (labels were white on near-white).

0.15.0: Layers row on the maps: Streets, Street names, Lots (off until ticked) and, on My Map, Property taxes (off until ticked). Street names are drawn on the map when zoomed in close, and streets get brighter. Find and My home zoom quietly (streets and the gold ring only). With Lots on, your own lot is outlined in gold with a card (PIN, acres, County look-up link). With Property taxes on, the city and school district layers are tinted and the Who taxes my home table opens. Choices are remembered in the browser only.

0.16.0: Member levels. Call signs come from Team-Registry members/<login>.json (via the registry feed). Each sync copies a member's call sign onto their profile name and locks the Name box; sets BuddyPress member type Team member (call sign + team roster) or Member at large; keeps everyone in the public Members at Large group (new sign-ups join on activation), which shows a Join a team guide. My Map, call signs on maps and address Find are for Team members only. Team groups cannot be joined or requested on the site; the GitHub roster decides.

0.16.1: Help text under profile boxes has no white background (BuddyPress paints .description #fafafa). Keeps the saved call signs if the registry feed has no members list (older or cached feed), so team members are not dropped to Member at large.

0.17.0: Property tax by lot. Lot tiles now carry each parcel's class, appraised value, assessed value, specials and solid waste fee from the County tax roll (no names or addresses). Clicking a lot (Lots on) shows a lot card and adds an Est. tax column to the Who taxes this spot table: assessed value × each government's mills, plus specials and fees, with a total.

0.17.1: 2026 County Clerk levies (State 0.000, County 26.755 and every city, school, township and district). School districts use the levy without the recreation commission, which is added where the County map has a recreation district. Residential lots subtract the $75,000 exemption from the 20-mill school general levy (K.S.A. 79-201x). Lot note reworded.

0.18.0: Selected lot marker (white dashed outline plus a pin; stays until another lot is clicked; the card says Selected lot or Your lot). Compare lots checkbox: click up to 6 lots (numbered markers; click again to remove) for a side-by-side table with one column per lot: class, acres, appraised, assessed, each government, school exemption, specials, waste fee, total, total mills and tax per $1,000 of value.

0.18.1: Tax tables end with: This data was pulled from the best available online sources and may not match county records.

0.33.2: Fix (the real cause of the wrong-office letter): plans pasted before 0.33.0 were saved without an office field, so the Do this now prompt still said "my elected official" even when the line began "President Trump,". The office and card are now filled from the item's text when a saved plan is shown, so no re-paste is needed.
0.33.1: Fix: a letter line with no office made the starter prompt say "my elected official", so the AI picked the member's own Representative and wrote a pass-it-on letter (James's LTR-0006 came back addressed to Rep. Estes, asking him to urge the President). The office is now read before a comma, dash or colon; the prompt says to address that office directly; and with no office, the prompt tells the AI to ask the member first, and the panel shows how to fix the line.
0.33.0: Click any item in the plan box to open "Do this now": a breadcrumb (My plan › This week › Letter › Sen. Moran (LTR-0001)), a starter prompt already filled in for that item with a Copy button (for letters: the office, the issue, the card, the reply date, the control documents and the letter rules), the steps for its kind, its link, and Log this letter, which opens the log form with the office, issue and today's date filled in. The plan list format also accepts | card=LTR-0001, | due=2027-01-31 and | office=… on a line.
0.32.1: Plan box tabs read This week first, then later weeks, then past weeks; the tabs and tick circles are navy with gold outlines instead of the theme's white buttons.
0.32.0: Weekly plan box on the member's own profile, under the icon bar: "5 or more items you plan this week to defend liberty and increase your spending power." The member's AI writes the plan as a list (a copy box gives the prompt and format); the member pastes it, ticks items done or dropped, and switches between weeks with tabs (Sunday to Saturday). Private to the member. Letters answered list at the bottom; Log a letter saves the office, issue and dates plus a fingerprint (SHA-256) of the front and back photos made in the browser; the photos never leave the member's computer.
0.31.3: The header's Me menu gains "Settings: password and email" (straight to the profile's Settings tab) and "Find a team".
0.31.2: The number inside a member dot stops at 9+ so it always fits; the words beside it keep the real level (Level 12).
0.31.1: Member dots count back. A member's level now counts every week in a row of team work still in GitHub's 90-day feed, not only weeks since the dots went live (Dec 26). Everyone is recounted once on the next GitHub read (Longbow: Level 7).
0.31.0: Onboarding polish after the first full test. Approved members get a Join the RuntimeRepublic organization button (github.com/orgs/RuntimeRepublic/invitation) with a check-your-spam note: in the approval email, on the team page, on the finish line's team step and on Find a team. The call sign shows under the profile picture. Member and group pages hide post cards. The team Members tab shows each member's finish line (for example Finish line 5 of 5) instead of No checklist.
0.30.4: An approved request shows the admin's finishing steps as a table (Step · Open · What to do there · Status), in order, with a status for each that updates after the sync. The call sign file link names the file and login in lower case (newguy-rr.json), as the Team-Registry check requires.
0.30.3: Ask to join fix. The filled-in GitHub links for the call sign file and the roster file kept their line breaks; before, the roster file came out as one line ("# NewGuyRole: memberJoined: …").
0.30.2: Find a team cards. Each team row starts with the team's banner and picture (its group cover image and avatar), then its name. The Runtime bar is five equal boxes in one row: a 20 px mark, the step name and what it means for this team (working on it, supports, not this team); a step the team has worked on gets a heavier border.
0.30.1: Runtime bar fix. The bar's marks and the finish-line check marks inside site boxes showed as huge circles, because the map's full-width picture style reached them; they now stay small (18 px).
0.30.0: Find a team. A Find a team tab on the member's own profile lists the open teams they can ask to join: Team America pinned first, then national, state, county and local teams (state and local only for the member's own place). Full and paused teams are left out. Each row shows the team's Runtime bar (five stages: an outline where the team supports it, a filled check where its record shows work), the bill it backs, what its work doesn't fix, seats, days left, last team action and Ask to join. Filters: level, control-document check boxes (AGCL, NBBF, NBEF) and a name search. A coverage box shows which controls have a national team. Each team page shows its Runtime bar at the top. Next step's Join a team opens the tab. Team files gain controls, record, bills, seats and not_covered.
0.29.0: Ask to join. A member with a GitHub username asks on a team's page (one request at a time) and can cancel. The team's admins get an email and see the request on the team page with Approve and Deny; site admins see every team's requests, and ones waiting over 7 days show on their profile. Approving emails the member and gives the admin filled-in GitHub links: the call sign file, the org invitation and the roster file. The nightly roster sync still decides who is on the team, and clears the request once they are. Next step reads Join a team, then Request sent. The Members at Large guide is rewritten for the new path.
0.28.2: The GitHub step stays in focus until it's done: a gold banner on every page for members without a GitHub username (Add it now / I need a GitHub account), the Next step icon becomes Add GitHub, and the edit page opens on the box with a hint. The box is checked when saved (a profile link or @name is tidied; emails and bad names are refused) and the account is looked up on GitHub. The GitHub username box moves to Base (Profile > Edit), right under ZIP code, instead of the end of My Districts; the help text says where it is. The Alerts icon shows dimmed as "Alerts off" if BuddyPress Notifications is switched off, instead of linking to a missing page.
0.28.1: My Map fix. With Compare lots ticked, clicking the map now adds lots to the comparison even right after Find; before, each click only moved the gold home ring until Save was pressed.
0.28.0: Members' home. Everyone lands on their profile after signing in (a page they were on the way to is kept). Members who can't write posts never see the WordPress back office: opening it sends them to their profile, where the Settings tab changes password and email. The black WordPress toolbar shows only to admins and editors. Finish-line marks are drawn in navy and gold instead of the check emoji, which some browsers color green.
0.27.0: Tool pages and the TOC rule. How to Train Your AI and Team Registry get one full-width column (no Table of Contents or newsletter column), like member pages; the list can be changed with the blts_tool_pages filter. Posts show their Table of Contents only with at least 800 words and at least 4 section headings; other posts hide it.
0.26.1: Fixes for 0.26.0 found on the live site. The Elementor page template had its own right-hand column (Table of Contents, newsletter box); it is now hidden on member, group, sign-up and activation pages. The debt clock and icon bar now sit under the profile image box (the page was not finished loading when they moved). The debt figure is fetched from an admin page when none is saved yet, at most once an hour.
0.26.0: Member profile layout. One full-width column on member, group, sign-up and activation pages (no Table of Contents or newsletter sidebar there). A thin national debt clock under the profile image box ticks every second from Treasury's latest Debt to the Penny figure, labeled "estimate" with the source date; the server fetches the figure (checked hourly, refreshed every 12 hours) and the visitor's browser calls no one. On the member's own profile: an icon bar (Train, Help, Alerts with an unread count, Next step) and the finish line at the bottom: five steps shown as a check or a circle with "N of 5", one button for the next open step, and a second and third team as stretch goals.
0.25.3: Sign in with any of three: call sign, email or username. WordPress already took the email and the hidden username; when neither matches, the plugin looks up the call sign and checks the password for that account. The sign-in box now reads "Call sign, email or username." Found in the fresh-user test: the new member typed their call sign and was told it wasn't registered.
0.25.2: Fix: account activation emails never arrived. BuddyPress sent them with its own mailer, which skipped the site's SMTP plugin (FluentSMTP). BuddyPress emails now go through wp_mail, so FluentSMTP sends and logs them.
0.25.1: Sign-up spam guard. The sign-up form gets a hidden box that people never see and a short timer; bots that fill every box or submit within 3 seconds are stopped with a plain message. No CAPTCHA, no outside service, nothing stored. Works with BuddyPress's email confirmation.
0.25.0: Member dots. Signed-in team members see each teammate as a dot: blue for a team member, gold with a number for weeks in a row with team work on GitHub, a ring for a missed week, a hollow gray ring after 4 quiet weeks, off the map after 90 days. White dots count website users not on a team, by county, no names. The Members tab lists everyone in the website group with their status. Sign-up has an optional County, State box. Dots keep one size on screen. Fix: members at large no longer see call signs on My Map.
0.24.0: Call signs for website users. The sign-up form asks for a call sign (checked as you type) instead of a username and name; the username becomes a hidden ID and people sign in by email. Label, profile name and profile address follow the call sign. Admins change a website user's call sign on Users > Edit; team members still use GitHub. Tools > Team Sync lists call signs to check. Fix: the required ZIP code box was missing from the sign-up form, so nobody could finish signing up.
0.23.0: Team maps open on the team's own place (state, county, city or school district), outlined in gold, instead of the whole country; pick All under State / province to see the nation. A city or district without a boundary on file opens on its county, then its state. Similar teams is now a closed list of links.
0.22.2: Clicking a tab in a group or profile menu (Home, Invite, Manage, and the tabs under Manage) keeps the menu in view instead of jumping to the top of the page.
0.22.1: Seats filled now counts the members synced into the team's group (it read only the team's onboarding list, so new teams showed 0). The Join button follows the sign-up setting: Create an Account when "Anyone can register" is on, otherwise the email-list page.
0.22.0: New Teams menu, built from the team registry. Teams are nested by place (United States, then each state, then its counties), each with its member count and status (shape plus word: on track, needs help, paused). Signed-in members see My teams first; everyone else sees Start here: Members at Large and Join a team. Footer row: All teams, Team Registry, Start a county team. Teams set their status with a status line in team.json.
0.21.0: One-click updates. GitHub builds the plugin zip on each new version and WordPress shows "Update available" on the Plugins page. After an update installs, the plugin clears its caches, runs the sync and purges the SiteGround cache by itself. This is the last version installed by uploading a zip.
0.20.0: Call-sign rosters. A team file can say "roster": "callsign": its members/ files are named by call sign (for repos that forbid usernames, like the Kansas-Property-Tax hub) and are matched to site members through Team-Registry/members. New team: Team Kansas (statewide, in the Kansas-Property-Tax hub).
0.19.0: My Map opens to members at large whose County, State box says Sedgwick County, KS (free test, no payments). Team members keep My Map anywhere. Address Find follows the same rule. The Members at Large page tells Sedgwick County owners how to open it.
