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

0.36.0: Order alerts and status (James, 2026-12-29). Stripe's checkout.session.completed webhook (POST /wp-json/blts/v1/stripe-webhook, verified with BLTS_STRIPE_WEBHOOK_SECRET in wp-config.php) opens a private issue in LeanOfficePro-LLC/orders using BLTS_ORDERS_TOKEN, with call sign, county, product and Stripe session only. A 'Your orders' panel below the services box shows Paid, Working ('working' label) or Delivered (issue closed), synced hourly; it stays hidden on the thank-you visit.
0.35.0: Members-only checkout (James, 2026-12-29). A Lean Office Pro services box on the member's own profile sells the Openness Survey ($4.97, tax included) through Stripe Checkout with Managed Payments; county and state come pre-filled from the profile and the order carries the member ID. Only members at large or team members with a verified GitHub name can buy. The $19.97 County Review shows only after an admin ticks 'Survey passed' on the user. The shop stays hidden until wp-config.php defines BLTS_STRIPE_KEY (a Stripe restricted key, rk_...).
0.34.0: GitHub name verification (James, 2026-12-29). After adding a GitHub username, a member proves it is theirs by pasting a short code (like BL-7Q4K) into their GitHub bio and pressing Check on their profile; the site reads the public GitHub profile. Ask to join stays locked until the name is verified; the finish line's GitHub step, the icon bar and a gold bar on every page point to Verify. Members already on a team count as verified. Changing the GitHub username needs a new check.
0.33.3: Do this now adds a "Check before you print" prompt for letters: the member pastes the letter back into their own AI, which checks office, one issue, placeholders such as [n], every footer link, the official address and date, sources and controls, no phone or account numbers, one page and plain words, and answers PASS or a numbered fix list. The starter prompt now links the card's wording and its open issue, and says to leave out the This issue line rather than write [n] when no issue is open.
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

0.37.0: Map another county (James, 2026-12-29). The $4.97 Openness Survey is now the County Map Check (same Stripe price): we map the county, or prove it can't be mapped yet and check up to 3 backup counties; the proof is the delivery. Map status for all 105 Kansas counties is read hourly from RuntimeRepublic/Kansas-Property-Tax data/counties.csv (map_status). If the member's county is mapped, a thin box replaces the services box: their orders and 'Sponsor another county'. That link opens the members' Kansas map on their own profile (?blts_map=ks): status by pattern and icon, a free do-it-yourself AI prompt per county, and the buy button with backup counties. Order issues list the backup counties. County shapes: assets/ks-counties.json (Census, public domain).

0.37.1: The Kansas county map uses the same navy colors as My Map (counties #22365e, lines #6f86b8, patterns on navy). The thin 'Sponsor another county' box now sits under the profile card.

0.38.0: County registry (James, 2026-12-29). Tapping a mapped county on the Kansas map opens its registry (?blts_county=FIPS on the member's own profile): groups that cover the county (county, then state, then national teams), and every local government that taxes there with its levy in mills, from the county's taxing data in Team-Registry, grouped by kind (cities, school districts, townships, fire, library and more), with the County Clerk source. The map and registries are for members at large and up.

0.39.0: Liberty at a Glance landing block, shortcode [blts_glance] (James, 2026-12-29). Top: the Nation card (debt clock, the Six Citizen Taxpayer Safety Bars, link to the full Federal card). An optional ZIP box looks up the state and county in the browser only (assets/zip-lookup.json, Census ZCTA to county; nothing is sent or saved) and asks the visitor to confirm the county. Mapped Kansas county: County Registry (members) and the property tax map. Not mapped: free first (map it with your AI), then the $4.97 County Map Check (members at large). Other states: the free path; paid checks open in Kansas first. Then Start my week and teams near you (counts only). Place it at the top of the home page; the logo stays the Home link.

0.39.1: Liberty at a Glance shows on the front page automatically, right under the icon header (the home page's Elementor theme template has no Post Content widget, so a shortcode in the page could not show). No page editing needed; the shortcode still works elsewhere and the block never shows twice.

0.39.2: The Kansas county map shows each county's two-letter code (the license plate code, such as SG for Sedgwick and SD for Sheridan), from the KanCare county abbreviation list. Marked counties show their status icon above the code.

0.39.3: The county card's Do it yourself section links straight to the hub's County map report form and to 'How a county gets mapped' (research, second-member or $4.97 check, Lean Office Pro builds the map files).

0.40.0: (James, 2026-12-29) The Do it yourself prompt ends by asking the member's AI for one JSON block (county-map-report/1, with the county and FIPS filled in) to paste into the hub's County map report form. Every buy button (services box, county map card, landing block) has 'See About Us before buying', linking to https://leanofficepro.com/about/ (the 2028 goal and the grand plan).

0.40.1: (James, 2026-12-29) A county with a paid County Map Check that isn't delivered yet shows as being mapped (dots, hourglass) on the Kansas map, and can't be bought twice. The County Map Check no longer asks for backup counties: if a county can't be mapped yet, we prove it with links, watch it weekly for 3 months, and send the county a public records request.

0.40.2: The Groups and Members directory pages (and Create a Group) are one column like member and group pages: no Table of Contents or newsletter column (James, 2026-12-29).

0.41.0: County registry for counties with a report (James, 2026-12-29). A county that isn't mapped yet but has a County Map Standard report (RuntimeRepublic/County-Map-Standard reports/KS/, read hourly) gets a registry too: its groups, the report's levies by kind with the level (for example Level 1: research, not yet verified), the verdict, what's still missing, review notes, and links to the levy sheet, review thread and report file. Its map card links to it. The team map (My Map and team pages) shows Kansas counties whose property taxes are mapped (gold stripes, thick gold outline) or being mapped (gold dots), on top of the member shading, with a key.

0.41.1: The Team Registry page opens with a Kansas counties block: how many counties are mapped, being mapped or have a report, a link to each one's County Registry (members at large), and the county map. The Teams menu adds a 'Kansas county map' link.

0.41.2: Private team repos (James, 2026-12-29). When GitHub answers 401, 403 or 404, Team Sync tries once more with a read-only fine-grained token from wp-config.php (define BLTS_TEAMS_TOKEN; Contents: read on the private team repos only). Public repos are still read without a key. The token is sent only to api.github.com and raw.githubusercontent.com.

0.53.0: Lots for the City of Riverside, California (pilot): parcel number, acres, assessed value (land + structures) and tax rate area, no names or addresses. Clicking a lot shows the 1% Prop 13 general levy estimate; voter-approved rates by tax rate area come later.

0.52.1: Riverside County gets streets and street names (Census TIGER 2024 roads). The Streets and Lots boxes now show only where that data exists, so counties without lots no longer offer an empty Lots layer.

0.52.0: Riverside County, California gets local stars: the county seat, all 28 city halls and all 23 school district offices (9 marked approximate). New watch value for school districts that have names instead of numbers, like "CA-school-riverside-unified". Open it at /map/?st=CA&county=riverside.

0.51.2: Fix: pages were blank for admins (0.51.1 reused a variable name in the Teams menu and broke the header).

0.51.1: Admins see every state with a team, member or member at large in the Teams menu's "Working on" picker, plus an "All states" choice. States with members but no team say so.

0.51.0: County views show a star for the county seat, every city hall and every school district office (Sedgwick County first: 1 + 20 + 10), red with "!" until a team watches, gold with the number of teams. New watch values like "KS-county-sedgwick", "KS-city-wichita", "KS-usd-266". The Map menu lists counties with a team or member under their state, and /map/?st=KS&county=sedgwick opens the county view.

0.50.1: A state view of the map (/map/?st=KS) shows that state's capital card first: its legislature star, the teams watching it by name, session dates with the official source, and the state's teams. The national capital card follows.

0.50.0: New "Watch" tab on each team page lists the team's human + AI watch duties from its GitHub watch folder (who holds each, which AI, how often, where it lands in The Watch, open or active). The national capital card names the teams watching each line.

0.49.4: New watch value "US-executive" covers all 15 executive departments. Team America now watches Congress and the executive branch.

0.49.3: Run now (and every plugin update) reloads the session dates and Map menu counts, so a new state or Congress in data/sessions.json shows right away instead of after 6 hours.

0.49.2: Washington, DC shows as the national capital: a star in a gold ring, with the same rules for Congress (session dates in data/sessions.json as "US"; teams opt in with "watches": ["US-congress"]; Team America is first). A gold leader line runs from the DC star to a "Washington, DC" label in the Atlantic, and a National capital card under the map lists the 15 department heads (always at work: red until a team watches, gold with a number when one does) and then Congress by chamber (Senate, House). Teams opt in with "US-dept-war", "US-senate", "US-house" and the like; "US-congress" counts for both chambers. The Map page title reads "United States – Teams and Robots" (or the state name).

0.49.1: Capital stars are 50% bigger with a larger, bolder number, so the count of watching teams can be read.

0.49.0: State capital stars on the Map page. Gold with a number = active teams watching that legislature (in session or within 30 days); red with "!" = in session and no one watching; hollow with "!" = session within 30 days and no one watching yet; hollow = not in session; faint = no team or member in that state. Teams opt in with a "watches" line in team.json; session dates come from data/sessions.json in Team-Registry (Kansas first).

0.48.2: The Map page legend, tip and county list sit in the dark card with the map, in light text, so they can be read.

0.48.1: The Map page is one full-width column (no sidebar), its heading sits in a dark bar so it can be read, and the extra state picker is gone (the map has its own).

0.48.0: The header's Map icon opens a new Map page (made once by the plugin: title "Map", slug "map", shortcode [blts_map]) with the national map first. The Map panel lists United States, then every state with a team or a member, with counts only. ?st=KS zooms the map to one state.

0.47.3: On the profile edit page the video shows once (above the GitHub username box), not again in the finish-line panel below the form.

0.47.2: Both "Why You Need GitHub" players use the standard YouTube embed and have a "Watch it on YouTube" link underneath, for when YouTube blocks the embedded player.

0.47.1: The same video also shows in the "Your finish line" panel at the "Create a free GitHub account" step (that button now opens GitHub in a new tab).

0.47.0: The 74-second "Why You Need GitHub" video (YouTube, privacy-enhanced embed) shows above the GitHub username box on the profile edit page while the box is empty.

0.46.2: The GitHub username box on the profile edit page has a "Create my free GitHub account" button that opens GitHub's sign-up page in a new tab (shown until the username is filled in).

0.46.1: The activation page now says "Almost done! Click Activate to turn on your account." instead of "Please provide a valid activation key.", which read like an error when the key was already filled in.

0.46.0: The ZIP-to-county table is now written into the sign-up and profile edit pages, so the county fills in on every browser (some browsers and SiteGround's bot check blocked the separate file). The table is half the size (assets/zip-county.json replaces zip-county-us.json). On the sign-up form, Complete Sign Up turns dark blue with a check mark once every required box is filled in correctly.

0.45.0: After a new member clicks Activate in the activation email, they are signed in and taken to their own profile edit page with a welcome note (Step 2: check ZIP and County, then Save). If County, State was left empty, it is filled in from the sign-up ZIP. Admin activations from wp-admin are unchanged.

0.44.1: Fix: the ZIP lookup now sends the site's own cookies, so SiteGround's bot check no longer blocks it (the county did not fill in for some visitors). A failed lookup can be retried by editing the ZIP.

0.44.0: On the sign-up and profile edit forms, typing a 5-digit ZIP fills in County, State for any U.S. county (for example 92501 to Riverside County, CA). The lookup runs in the browser from a file in the plugin; the ZIP is never sent anywhere. A county typed by hand is never overwritten. Also fixes the giant Caps Lock icon under the password box.

0.43.0: The Teams menu has a "Working on" state picker. National teams always show; state and county teams show only for the picked state. It starts on the state in your profile, and your pick is remembered in this browser.

0.42.0: (PR #43, rebased) Each tab on a team page has its own address (#status, #members, #action, #ideas, #news, #calendar, #log), so a link can open it. The Log tab also shows work logged in Team-Registry, with the My week and First job prompts. Fix: Refresh from GitHub returns to the team page instead of the home page.

0.54.0: My Districts panel on Settings > Profile Visibility (James, 2026-12-30). Members see their own district values with Add/Edit buttons and a link to their state's best district lookup page (assets/district-lookups.json; Kansas VoterView, California Find Your Representative, USA.gov otherwise). A gold bar on every page says how many districts are missing until all are filled; None or At-large counts as filled. Only one gold bar shows at a time: GitHub username first.

0.55.0: Vote tab on team pages (James, 2026-12-30). A vote is a Team-Registry issue titled "[team-slug] Vote: question" with the vote label, opened by someone on that team's roster. Members vote on the site (Yes/No buttons, written to the issue as a comment through BLTS_VOTE_TOKEN in wp-config.php) or with a thumbs-up/down reaction on GitHub; the latest vote per member counts. Open 7 days (closing the issue ends it early); passes when at least half the roster voted and Yes beats No. Run now saves each team's roster for voting.

0.56.0: One vote rule for every team vote (James, 2026-12-30): a vote passes when Yes votes are more than half of the team's active members (team work in the last 4 weeks), with at least 2 Yes votes, within 7 days. The Vote tab shows the Yes count needed and the active member count.

0.57.0: Drafts tab on team pages (James, 2026-12-30). Team members write essays, video scripts, movie plans, letters and podcast scripts on the site. Each draft is filed in the team's own repo (branch draft/<name>, file drafts/<type>/<name>.md, one pull request); every save is a version and comments are pull request comments. Steps: Draft, Team review, Fact check, Team vote; merging the pull request = Approved. Needs BLTS_DRAFTS_TOKEN in wp-config.php (team repos; Contents and Pull requests read/write). Members only; text only.

0.58.0: GitHub App sign-in (James, 2026-12-31). The site signs in as the "Blueprint Liberty Bot" app (App ID 6481934, all RuntimeRepublic repositories) with the private key file kept one folder above public_html (blueprint-liberty-bot.pem, permissions 600), and makes 1-hour keys by itself. Votes, drafts and comments show as the bot, not a person; new team repos are covered automatically. Tools > Team Sync shows whether the app is connected. The old tokens still work as a fallback until removed.

0.59.0: Clearer Members tab (James, 2026-12-31). Built live from the roster saved at each sync, the call sign files, website accounts and the group: one row per person with a setup checklist (Website, Call sign, Roster, Group, County, Districts n of 7), what is missing named, and a status line counting each step. Check marks and words, never color alone; counties and districts are never shown, only whether they are set.

0.60.0: Members tab lists people invited or asking to join (James, 2026-12-31): Ask to join requests (waiting or approved), website group invitations and group membership requests, with since date and the next step. Call signs only, never emails. GitHub org invitations are not read.
0.61.0: Team newsletter (James, 2026-12-30/31). One combined email per member ("Your teams this week") with an approved section from each team. Newsletter tab: auto-draft from open votes, drafts in review, the next 14 days and news; group admins/moderators edit and approve; members pick Mon/Wed/Fri, weekly (Friday) or off. Tools > Team Newsletter: master switch (off by default), in-session switch, send hour, mailing address (required), send-me-a-test. One-click signed unsubscribe link and List-Unsubscribe header. Sent with wp_mail (FluentSMTP), 100 an hour. Sent sections are archived on the tab. Team page footer no longer says read-only.

0.62.0: Listener groups (James, 2026-12-31). Pilot Exit Point Listeners: free public group, goal meter (100 confirmed FairTax letters by Apr 15, 2027, pace per week), captain-set "This week's job", Log my letter (office, date, how sent; no address; 3 a day), a second member confirms, confirmed cards filed by the bot as closed issues in RuntimeRepublic/Team-America (label listener-letter). Tools > Listener Group creates the group and sets target and deadline.

0.62.1: Exit Point Listeners fix (James test, 2026-12-31): the site hides BuddyPress join buttons, so listeners had no way in. The group page now has its own "Join Exit Point Listeners (free)" button, and the GitHub reminder bars stay off on the listener group (no GitHub needed there).

0.63.0: Listener walkthrough (James, 2026-12-31). On Exit Point Listeners, a step panel sits under the goal meter until the member's first letter is confirmed: 1 account (sign-up returns to the page), 2 join, 3 find your members of Congress (house.gov, senate.gov by state, U.S. House district from My Districts), 4 write and send with your own AI (copy prompt), 5 log it, 6 get confirmed and confirm one, optional 7 ready for a team (GitHub username, verify, Ask to join Team America). Back/Next and step bar; actions run in the background without reloading; progress saved to the account; every step shows without JavaScript. Afterwards it folds into a Done line.

0.63.1: Walkthrough fixes (James, 2026-12-31): step 3 is done automatically when the U.S. House district is already in My Districts ("Already in your profile", no Got it button). The Letter cards box refreshes in place after a walkthrough action (it showed "No letters logged yet" until a reload).

0.64.0: Listener letter PDF (James, 2026-12-31). Walkthrough step 4: pick your AI service, "My AI can't make a PDF" box, an interview prompt built from the GitHub back file (Team-America letters/backs/hr25-cosponsor.json), paste the one labeled block back (LETTER, ASK, QUOTE, BARS, LIFE BETTER), check and change everything (bars pre-filled, overrides allowed, count line live), pick House or Senate and the office (officials file or typed), your name and return address (optional remember on this device), Make my letter PDF (page 1 letter, page 2 At a glance: Ask, Quote, six bars with Sender's score labels, count, how life will be better, where it stands, rules, sources, push back). Built in the browser; the letter, names and addresses never reach the site. The card logs the AI service, House/Senate and the sender's bar numbers (with the team numbers); confirmed GitHub records include them.

0.65.0: Listener letter matches the LTR-0006 (Trump letter) layout (James, 2026-12-31). Front: Times business letter, signature space, issue footer from the back file, "Over: the request at a glance, for staff." Back: navy header with sender and date, The ask, gold quote box, six bar tracks (gold diamond now, hollow diamond if you act, triangle/double-line labels, one-line notes, Sender's score marks), navy count banner (scored, indirectly, no change, worse), how life will be better, examples (optional), where it stands, what the rules say, up to 4 QR codes (the member picks a video for YouTube and Rumble QR codes, or turns them off; reply and join QR codes from the back file), sources line. Reads letter-back/1 and /2. "My AI can't make a PDF" now starts unchecked. QR codes drawn in the browser (assets/qrcode.min.js, qrcode-generator 1.4.4, MIT).

0.65.1: "See an example letter" (James, 2026-12-31): a button under the goal meter and in walkthrough step 4 opens a SAMPLE-watermarked two-page letter built live from the GitHub back file (same layout as a real letter), so listeners see the goal before they start. No file stored.

0.65.2: Letter PDF fixes from James's Edge test (2026-12-31): navy header and count banner now print without turning on "Background graphics" (print-color-adjust: exact); the back file is re-read every 15 minutes (was 1 hour) and right away on Run now, so a merged change to the back shows up at once; lighter SAMPLE watermark.

0.65.3: The page always makes the official letter PDF (James, 2026-12-31, after a test where Claude built its own PDF with a different layout). The AI always ends with the paste-back block; the old "My AI can't make a PDF" box is replaced by "Also let my AI make its own PDF draft" (off by default, labeled as not matching the official layout).

0.66.0: AI-first letters (James, 2026-12-31). Step 4: the prompt has the member's AI interview them and make the two-page PDF with Team-America's make_letter.py (AIs that run Python) or LAYOUT.md (others), plus a backup block. c. Check your AI's PDF: the checklist from the back file; "My PDF passes" unlocks only when every line is checked; "Something's missing, or my AI can't make PDFs: use the website" opens the website letter maker (paste-back, now the backup). Step 5 (Log it) asks which AI helped, House or Senate, and the six bar numbers (team numbers pre-filled, or the ones from the website maker).

0.68.1: Office pages and the reply page no longer show "Page not found" in the tab (WordPress, the theme and Yoast now treat them as pages). At a glance rows keep a white background on every theme, with a light hover and a gold focus outline.

0.68.0: Office Holder pages (James, 2026-12-31). /office/ lists offices; /office/<seat>/ (ks-04, ks-sen-c2) shows the official portrait (from a public link in officials.json), then tabs: Reply (the reply page filled in for that office), Overview, At a glance (each bill by number, this office's vote, six AGCL rating columns 0-10 and the average; tap a bill for its page: where it is in the process, committees, this office, our rating, links), Six bars (constituents' scores from confirmed letters in the last 10 days, hidden below 5 letters, with a daily trend), Letters (counts by campaign), Record, Replies, Candidates (only with a dated source), District map (map image plus members by county, counts only), Watch log (official sources only), Money (FEC link). #reply, #glance and #bill-hr25 open those views with no reload. Data from Team-America letters/officials.json and bills/ratings.json. The letter's reply QR now opens that office's page (back file office_url plus the official's seat ID); website letter maker and AI prompt pass the seat ID.

0.67.0: Office replies and LTR cards (James, 2026-12-31). New /reply/?ltr=0007 "Reply from the Office Holder" page: 1 reply to the constituent directly (recommended), 2 where we look for a press release on the office's official website, 3 a simple formal form (office, chamber, position, optional press release link checked on house.gov or senate.gov for a mention of the bill, short reply, may-we-publish, official email). Published only after (1) the staffer clicks a one-time confirm link sent to a house.gov or senate.gov address and (2) an admin calls the office's public phone number and marks it confirmed under Tools > Office Replies; then the bot posts it on the LTR card and the listener page shows it (otherwise "received, not yet confirmed"). Staff email deleted after confirm or reject. Spam guards: honeypot, signed timestamp, 5 an hour per address. Confirmed listener letters are now recorded as comments on the campaign's LTR card (LTR-0007 = #60). Letter PDF: campaign video plus the member's chosen video, one QR each with Rumble as text. Prompt: respectful tone, one issue, one personal sentence, scorecard stays on the back, numbers only with a source, recheck offices after Jan 3.
