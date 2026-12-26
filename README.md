# Feinwerk Campaign Score

## Description

**How clean is your campaign tracking? Campaign Score answers with one number, and shows you what to fix.**

"newsletter-november", "newsletter_november" and "newsletter november" are one campaign, but Matomo reports three. Values
like these split your campaign reports and make every comparison wrong. Campaign Score reads the campaign reports Matomo already has and
gives you the share of campaign visits with clean values, for any website, period and segment.

- **One score with context:** the score of the period with a verdict, its change to the previous period, a small trend
  line and a bar per field that shows where points are lost, also as a dashboard widget with the top findings.
- **What to fix first:** every finding shows the score points it costs, and the findings are sorted by them.
- **The trend:** Campaign Score over time shows whether your campaign data gets cleaner. One click sends you the score
  every week by email, and a drop of 5 points or more opens that email.
- **Every finding with a fix:** spelling variants, possible typos, unusual mediums, missing values, source aliases
  such as "fb" for facebook, separators and names outside your pattern, each with the field, the visits and a
  suggestion.
- **Context for each finding:** where the value occurs, whether it still arrives, what the campaign brought in all its
  spellings together, what is new since the previous period, and the matching visits in the visitor log with one click.
- **Your rules per website:** values marked as correct, usual mediums (one click adds an unusual one), the separator and
  an optional pattern for campaign names.
- **All websites at once:** the score of every website in one table, compared with the previous period, a
  correction list as CSV and your clean values as a naming convention file.
- **More fields with Marketing Campaigns Reporting:** with this free plugin, Campaign Score also checks source, medium,
  content, group and placement.

Campaign Score reads only Matomo's archived reports, never the raw visits, adds no archiving and no tables of its own,
and sends nothing anywhere, apart from an optional thumbs up or down on whether the report helps you.

**Works with Feinwerk Campaigns:** keep new campaign links clean from the start with Feinwerk Campaigns, which takes
your naming convention from Campaign Score.

**Get started:** open *Acquisition › Campaign Score*.

**More Plugins for Matomo by Feinwerk:** install [Feinwerk Connector](https://plugins.matomo.org/FeinwerkMarketplaceConnector)
from the Matomo Marketplace to discover, install and update all Feinwerk plugins, free and paid, right in your Matomo.
Documentation: [plugins.feinwerk.io](https://plugins.feinwerk.io/en/plugins/FeinwerkCampaignScore).

## Requirements

- Matomo 5 (5.12 or later), PHP 8.1 or later
- Versions: Matomo 5: version 5.x of this plugin, Matomo 6: version 6.x of this plugin
- Optional: the free plugin Marketing Campaigns Reporting. With it, Campaign Score also checks campaign source and
  medium; without it, the campaign name and keyword. While it is not active, a line in the score card names it, linked
  to where you can get it.

## Installation

From Matomo's own Marketplace (**Administration → Platform → Marketplace**, search for "Campaign Score"), with one
click through the Feinwerk Marketplace Connector (**Administration → Feinwerk Plugins → Discover**; the connector itself
is on the Matomo Marketplace too, search for "Feinwerk") or as a ZIP file, see [Installing plugins](https://plugins.feinwerk.io/en/docs/installing-plugins). To install the ZIP
by hand, copy the folder to `plugins/FeinwerkCampaignScore` and activate it under
**Administration → Plugins → Manage Plugins** or on the command line:

```
./console plugin:activate FeinwerkCampaignScore
```

## Usage

Open **Acquisition → Campaign Score** (right after Campaigns). The page follows the website, period and segment you
selected.

**The score** is the share of campaign visits whose values are all clean, shown together with its basis, for example
"650 of 800 campaign visits with clean values". With Marketing Campaigns Reporting the campaign name, source and medium
count; without it, the campaign name. A value is clean when it

- is written in lowercase,
- uses only the letters a to z, the digits 0 to 9, underscore, hyphen and full stop,
- is not a deviating spelling of another value and no known alias of a source (see below),
- has at least one letter, for campaign names, unless the pattern for campaign names allows only IDs (a setting for
  all websites switches this off),
- follows the separator and, for campaign names, the pattern of your convention, if you set them,
- and, for the medium, is in the list of usual mediums,
- or when an admin marked it as correct for the website.

Next to the score you see a verdict (good, needs work, poor), how it changed compared to the previous period ("+6
points compared to the previous period"), a small line with the score of the last eight periods and, with Marketing
Campaigns Reporting, a bar for campaign name, source and medium that shows where the points are lost. The card also
counts the findings fixed since the previous period: those whose values have no visits any more while the clean
spelling is in use. Where the score changed, a line says what the change comes from and what is left for everything else.
A lower score: the new findings ("5 new findings -13 · the rest +2"), with a link that shows only these, or, where findings
from before got worse, those ("2 findings cost more points now -7"). A higher score: what was fixed, what is gone (a campaign that
ended), what costs less now and what is new, the two largest of them ("3 findings gone +13 · 2 new findings -7 · the rest +4").
A single finding has its name there: "winter sale → winter-sale fixed +7 · 4711 costs fewer points +11", "new year deals! is new -33"; a source or medium with its field:
"crm (Campaign medium) is new -10". Where such a new or worse value has not arrived in the last 7 days, the line says that, too: "crm (Campaign medium) is new -10
· ✓ no longer arriving". A click on findings that cost
more or fewer points now marks their rows in the table; a click on the number of those that are fixed or gone shows which ones they
were, the fixed ones with what they became ("winter_sale → winter-sale"). Without the bars per field, the card names the next step: what fixing the top 3 findings brings (a single one with its name, if that is short), with a
button that leads to them. Where none of the values that cost points in the period shown has arrived in the
last 7 days, for example in a past month, the card and the dashboard widget say so. The findings follow the score card; below them,
**Campaign Score over time** shows the score as a graph. *Send me the
Campaign Score every week by email* creates a Matomo email report with the score and the findings, each with its value first, its problem and suggestion below it, and a note
where it no longer arrives; when the score fell
by 5 points or more, the email opens with that news and marks the new findings. The heading gives the score and, from 5 points on, its
change, a rise as well: "Campaign Score: 83% (+5)". For a clean website the email says so, also when it contains the findings alone. "Why it changed" names what made the change
to the previous period, as the score card does: "new year deals! is new -26 · 4711 gone +17", and whether the only cause of a
lower score no longer arrives: "crm (Campaign medium) is new · ✓ no longer arriving", with the whole change in points beside it. The line "Still to fix" gives the findings
that cost points and whose value still arrives or may still arrive, for example "2 of 5 that cost points" or "nothing, none
of the 5 still arrives"; it is missing on a website without campaign visits in the last 7 days.

**Did the correction work?** A finding about a campaign name, source or medium says when its value was last seen, unless
that was today or yesterday: "last seen Nov 16, 2026", "not since Nov 9, 2026" (not in the last seven
days) or "no longer arriving" (not in the last 14 days). So a corrected link shows within days, while the finding keeps
its points until its period ends. A finding whose value was not seen for seven days moves below those that still cost
points. The answer comes from Matomo's daily reports of all visits, whatever period or segment you look at. Where they
cannot tell, the finding says nothing about it: when a day groups rare values as "Others", or shows the value in another
case or with other accents, because Matomo's database puts "Spring-Sale" and "spring-sale", or "été" and "ete", into one
row per day.

**The findings** list every problem with the score points it costs, the most first: fix the top ones first. A visit
with two problems counts half for each. Together the points make up what the score misses, apart from rounding and from
the visits whose values Matomo's reports do not name (rows grouped as "Others", or a source or medium that cannot be
told apart). Several spellings of a value show as small labels with their visits; the clean spelling has a tick and stands in the column
"Suggestion", in narrow tables beside the others. Under each
value you see where it occurs (campaign name, source and medium; a row with one value leaves out its own field, and several spellings of a campaign
name leave out the name where all of them share one source and medium; where only the spellings to change
do, it says "Other spellings in"), and findings that were not there in the previous
period are marked "new". The labels above the table filter the findings by type or show only the new ones, and a line below
them says what fixing these findings brings together, or that none of them has arrived in the last 7 days; narrow tables show the labels only while not all findings are in view. Where a
finding costs at least half a point more or less than in the previous period, the points it cost then stand below its points ("+5.2",
"was +1.7"). A
suggestion is always a clean value; where the value is in use in a clean spelling already, it is that one. A spelling you
marked as correct counts as clean: the other spellings get it as their suggestion, unless a clean one in use has as many
visits or more (an unusual medium stays one: add it to the usual mediums). For keyword and content, which hold free text, it is a spelling that is in use. Rows without a suggestion say
what to do, unless the value stopped arriving.

| Problem | What it means | Suggestion |
|---|---|---|
| Spelling variants | Values that only differ in case, spaces, underscores, hyphens or full stops, such as "Newsletter", "news_letter" and "newsletter". Only the suggested spelling counts as clean. When no spelling would be clean (number only, unusual medium, outside the pattern), all spellings are one finding of that problem. | The most visited clean variant, else the clean form; for keyword and content a clean variant that is in use, else the most visited one |
| Source alias | Another spelling of a large platform as source, such as "fb" or "m.facebook.com" for facebook. | The usual name, here "facebook" |
| Format | A value with capital letters, spaces or other characters, such as "Black Friday 2026". | The clean form, here "black-friday-2026" (umlauts spelled out, accents removed; none where letters of another script, such as Cyrillic, would be lost) |
| Unusual medium | A medium that is not usual (see the setting *Usual mediums*), such as "facebook-ads". | Use a medium from the list, or add yours to it |
| Separator | A value with the other separator than your convention, or one that mixes hyphen and underscore, such as "black-friday_2026"; a usual medium written with another separator than in the list, such as "social_media" for "social-media". | The value with the right separator |
| Outside the pattern | A campaign name that does not match the pattern of your convention. | Rename it to fit the pattern |
| Missing value | Campaign visits without a campaign name, source or medium (with Marketing Campaigns Reporting). | Add the missing parameter to the links |
| Number only | A campaign name without letters, such as "12345", "2026-11" or an ad platform's campaign ID. It says nothing in your reports. Where the pattern for campaign names allows only IDs (no names such as summer-sale), the pattern decides instead: a number that matches it is intended. The check can also be switched off in the settings for all websites. | Use a readable campaign name (admins can also mark it as correct; where all campaign names of the website are IDs, Campaign Score offers the pattern for IDs in one click; where readable names are in use too, it offers to mark all campaign names of digits only as correct) |
| Possible typo | Two values with the same words except one longer word (six letters or more, in a value of eight or more) with one letter wrong, missing or too many, or two neighbours swapped, such as "newsleter-november" and "newsletter-november", when the more visited one leads to a clean value. Values that differ in a short word, such as a month, a language or a variant ("sale-de" and "sale-fr"), are different campaigns. A hint only: it does not lower the score. It stands in the row of the finding on the more visited value where there is one with the same suggestion, such as its spelling variants. | The more visited value |

With Feinwerk Campaign Manager 5.7.0 or newer, a finding on the campaign name says when someone has put all its spellings
together as one campaign there. The score and the points stay as they are: Matomo's own reports still tell the spellings
apart, so correcting the links stays worthwhile. Where nobody has done so yet and the spellings differ only in
spaces, hyphens, underscores or dots, or in one letter of a name of six characters or more, users with write access see
the link "Count together" to the page where they can (not in embedded widgets): it works for past
days too, while a corrected link only changes new visits. Spellings that differ only in case count as one there anyway.

Campaign keywords (`utm_term`, `mtm_kwd`) and content are only checked for spelling variants: they often hold search
terms or ad texts with spaces. With Marketing Campaigns Reporting, campaign group and placement are checked as well.
Keyword, content, group and placement do not count in the score.

**Rows of the findings table** have these actions, *Visits log* when you move the mouse over a row, the others as small
buttons:

- *Visits log* (Matomo's segmented visitor log) shows the visits with exactly these values, so you find the links that
  produce them.
- *Mark as correct* (admins of the website): the value counts as clean from now on and is no longer a finding. Matomo
  asks for confirmation first and, for one value, says what the score of the period is afterwards; in a row with
  several values you tick the ones that are correct (a possible typo beside other spellings is ticked alone), and the
  list says why they are there. Where only a possible typo is left to check, the button reads *Not a typo*. These
  values are listed in the website settings under *Campaign values marked as correct*, where you can remove them and
  add others (at most 500 per website). Such a value counts as clean in every field.
- *Add to usual mediums* (admins, for an unusual medium): the medium counts as usual for the website from now on, in its
  clean spelling (Facebook Ads becomes facebook-ads). A line above the findings then says so, with *Take back*. Later
  you find it in the website settings under *Additional usual campaign mediums*.

**Downloads** with the score card (only for a period with campaign visits):

- *Download correction list (CSV)*: one line per value to fix, with field, problem, visits and suggestion, to work
  through or to pass on to the team. Opens in Excel, Numbers and LibreOffice.
- *Export as naming convention for Feinwerk Campaigns* (admins of at least one website): the clean values of the
  period as a file that Feinwerk Campaigns can take over as a starting convention. It holds only values and their
  visit counts, nothing about visitors, and is not sent anywhere: you download it and decide what to do with it. It is
  the first step of the guide to Feinwerk Campaigns beside the score card (see "Tips from Feinwerk"); once that guide
  is hidden, the export is a link under the score again. In Feinwerk Campaigns, *Suggest a naming convention*
  (https://app.campaigns.feinwerk.io/convention/suggest, the guide's second step) takes the file: you review its
  values, and only the ones you select are added; nothing existing is changed or deleted, and the file is deleted
  after at most 30 minutes.

**Dashboard widgets:** under **Dashboard → Add a widget → Acquisition** you find *Campaign Score* (the score, the three
largest problems with their fix or, while the value still arrives, what to do, and a link to the full report; where nothing
that costs points arrives any more, a sentence in place of the problems) and *Campaign Score over time*. Users
with access to more than one website also get **Campaign Score of all websites**, a table with the score, the campaign
visits, those with unclean values and the findings of every website for the selected day, week, month or year, at the end of the report page and as a
dashboard widget. With more than ten websites it loads on a click, with more than 100 it shows the 100 websites with
the most visits. The website with the most visits with unclean values stands first; a click on a column heading sorts by that
column, a second click turns the order round. In a narrow column and on a phone, where the table is a list without headings, a choice
above it offers the same from four websites on and says which website comes first, such as "Lowest score first" or "Largest fall first", which also
compares with the previous period where that is not done yet. Websites without campaign visits in the
period are folded into one line at the end of the table that opens them. With up to ten websites, and up to 1,000 campaign names in the previous period together, the table shows the
change to that period at once. Otherwise, and with a segment or where Matomo archives reports when they are viewed,
*Compare with the previous period* sits above the table. A lower score is a link to its cause: the new findings of that website, or, where the findings from before got worse, all of them, the largest first.

**Alerts and email reports:** *Campaign Score over time* is a regular Matomo report, so you can add it to scheduled
email reports, and, where the plugin Custom Alerts is installed, create an alert when the Campaign Score falls below a
value of your choice. A period without campaign visits has no score, and Matomo fills a missing value with 0 in its
processed reports: an alert can then also fire on a day without campaign visits.

**Under Matomo's campaign report:** the campaign names report (Acquisition → Campaigns) shows one line with the
Campaign Score of the same period and segment and a link to the findings, for everyone who can view the website.

**Settings for all websites** (super users, **Administration → System → General settings → Feinwerk Campaign Score**):

- *Usual mediums*: one medium per line. The default list holds common mediums that the plugin Feinwerk Channel
  Grouping assigns to a channel as well (for example `cpc`, `email`, `social`, `display`, `affiliate`, `referral`); the
  whole default list is shown below the field. While the list still holds all of them, also with
  mediums you added, mediums that start with "paid", contain "cp", "video", "mobile" or "notification", or end with
  "push" count as usual, too, such as `paid_social`, `shorts-video` or `web-push`. Any other list says exactly what is
  usual. Empty the field and save to go back
  to the default list.
- *Separator in campaign values*: either (only values that mix both are a finding), hyphen or underscore. A medium of the
  list counts in the separator you choose: with underscore, `social_media` is the usual spelling of `social-media`.
- *Pattern for campaign names*: optional, a regular expression every campaign name should match, for example
  `^[0-9]{4}-` for names that start with a year.
- *Recognise source aliases* and *Show possible typos*: both on by default.
- *Report campaign names without letters*: on by default. Where the pattern for campaign names allows only IDs (no
  names such as summer-sale), the pattern decides instead, so a team that names campaigns by ID sets a pattern such as
  `^[0-9]+$`, or switches the check off. Admins of a website can set `^[0-9]+$` in one click too. Where the click
  raises the score, Campaign Score says so first ("Your 3 campaign names are IDs") with the score the click reaches on
  the button: in the score card where numbers cause most of the missing points, above the findings, and in the
  dashboard widget under its top findings; else it asks. On a website that also uses readable campaign names, where the
  pattern would lower the score, or under a readable pattern, Campaign Score offers to mark all campaign
  names of digits only (IDs) as correct instead, in the score card where numbers cause most of the missing points and
  in the dashboard widget, else above the findings, each with the score the click reaches. Spellings that share a
  finding with another spelling (202611 beside 2026-11) are left out: that finding keeps its own button. These
  confirmations show the score of the period before and after. Above the findings the offer stands with the labels "All"
  and "Number only", not while another label is chosen. Where the website's own ID pattern is in force, the
  score card shows it with Remove; where no pattern is in force and two or more values are marked as correct, all of
  them IDs, the score card shows them with Take back; the dashboard widget shows the same under its top findings after
  its own click, with or without the findings widget beside it. Otherwise the line above the findings offers these
  buttons. It names the pattern
  in force and the values marked as correct, each of which can be taken back in one click (the values marked as
  correct all at once, also those marked one by one earlier), and always links to the website settings. Where the
  page offers a way for IDs, the "Number only" findings it covers carry that button in their row where the score
  card carries the offer ("Only this value" beside it marks a single value); the dashboard widget carries it once, in
  its line under its top findings.

**Settings per website** (admins of the website, **Administration → Websites → Manage**, edit the website; each
description starts with "Feinwerk Campaign Score:"): *Campaign values marked as correct*, *Additional usual campaign
mediums* (added to the list that applies), *Own list of usual campaign mediums* (replaces the general list),
*Separator in campaign values* and *Pattern for campaign names*. Empty fields use the settings for all websites.

Campaign Score changes no tracking data. It reads Matomo's existing campaign reports when you open the page, and it
stores only your settings and the values you marked as correct.

## FAQ

**Do I need Marketing Campaigns Reporting?**
No. Without it Campaign Score checks the campaign name and keyword; with this free plugin also source, medium, content,
group and placement.

**Does Campaign Score change my data?**
No. It only reads the campaign reports Matomo already archived and stores your settings per website.

**Where do I find more Feinwerk plugins?**
Install Feinwerk Connector from the Matomo Marketplace. It lists all Plugins for Matomo by Feinwerk, free and paid, and
installs and updates them with one click.

**How does Campaign Score handle capitalisation?**
Without Marketing Campaigns Reporting, Matomo writes campaign names and keywords in lowercase. Marketing Campaigns
Reporting keeps the original capitalisation by default (its setting "Keep campaign parameter capitalisation"), also in
Matomo's own campaign report, so Campaign Score can show values such as "Black Friday 2026" as not clean. Values that
differ only in capitalisation ("Newsletter" and "newsletter") are usually grouped into one row per day by Matomo's
database, under one of the spellings; Campaign Score then sees only that spelling, and finds such variants only where
different days used different spellings. If you switch the setting of Marketing Campaigns Reporting off, it writes all
values in lowercase from then on, and only variants such as "news_letter" and "newsletter" remain.

**What does "could not be checked" mean?**
For large accounts Matomo groups rare rows of its campaign reports as "Others" (by default after 1,000 rows, and after
50 campaign names per source and medium). The values in these rows are unknown, so their visits are left out of the
basis of the score. The same applies to values masked by Matomo's privacy setting for campaign parameters, and to
campaign visits from before Marketing Campaigns Reporting was activated: Matomo knows their campaign name, but not
their source and medium.

**Why did the score change after I edited a setting or accepted a value?**
The score is computed when you open the report, so a change applies at once, also to past periods.

**Does Campaign Score work on large Matomo instances?**
It reads only Matomo's archived reports, never the raw visit data, and adds no archiving of its own. The table of all
websites reads the reports of at most 100 websites, ten at a time, keeps the result for 15 minutes and, with more than
ten websites, loads only when you click its button. For a date range it asks for a day, week, month or year, because
Matomo would compute the range for every website. As everywhere in Matomo, reports load fastest when the archiving runs
as a cron job (browser-triggered archiving switched off).

**Which source aliases does Campaign Score know?**
Only spellings that cannot mean anything else: for example fb, facebook.com and m.facebook.com (facebook), ig and
instagram.com (instagram), adwords and google ads (google), linkedin.com and lnkd.in (linkedin), yt and youtube.com
(youtube), bing ads and microsoft ads (bing). If your team uses one of them on purpose, accept it for the website or
switch the aliases off.

## API

- `FeinwerkCampaignScore.getScore`: the row's `label` (always `campaign_score`, by which Matomo's comparison of periods
  finds it), the score in percent (`score`), the score of the previous period
  (`previous_score`, for a single period) and the basis (`clean_visits`, `checked_visits`, `campaign_visits`,
  `unchecked_visits`), `with_source_medium`, the clean share of each field (`score_name`, `score_source`,
  `score_medium`), the number of `findings`, the findings fixed since the previous period (`fixed_findings`), the score points these cost
  in that period (`fixed_findings_points`, up to four decimals), the findings that cost points then and whose values have no visits any
  more without counting as fixed, as with a campaign that ended (`gone_findings`, `gone_findings_points`; none of a field with
  visits under "Others", which may hold the value), the value of a single fixed or
  gone finding (`fixed_value`, `gone_value`), which findings those are (`fixed_list`, `gone_list`: `type`, `field` and the
  `values` to correct of each, in `fixed_list` also the `suggestion`, the clean spelling in use now, at most 100; not in the
  formats CSV and TSV) and the new ones (`new_findings`); for a single period also the findings that cost points (`point_findings`) and those of them
  that are still to be fixed (`open_findings`: all but the ones whose value stopped arriving); where findings cost
  points, both are missing on a website without campaign visits in the last 7 days, and always with `withArrival=0`. For several periods (as in the score over
  time) each period has the score and its basis, without `findings`: they are read for the score only, a few periods at
  a time.
- `FeinwerkCampaignScore.getFindings`: one row per finding, the most score points first, with `label` (the value or the
  spelling variants), `nb_visits`, `nb_conversions` (all goals and orders of these visits), `score_gain` (the score
  points the finding costs, up to four decimals), `type` (`variants`, `alias`, `format`, `unusual_medium`, `separator`,
  `pattern`, `numeric`, `incomplete`, `similar`), `field` (`name`, `keyword`, `source`, `medium`, `content`, `group`,
  `placement`), `suggestion`, `values` (the visits per spelling), `typos` (those of the values that may be typos of the
  others: they stand in the row of the finding on the value they are close to, whatever its type, and only without one
  that suggests the same spelling in a row of type `similar`; `nb_visits` and `nb_conversions` count them, `score_gain` does not; one that joins a row
  does not make it `new`), `conversions_together` (of all these values; for a
  typo hint also of the more visited one), `contexts` (where the values to change occur, at most three places), `one_place` (1 where
  all spellings of a campaign name occur in one source and medium only), `one_place_to_change` (1 where those to change do), `new`, `previous_score_gain`
  (the points the same finding cost in the previous period, not there for a new one), `arrival` and `last_seen` (for
  name, source and medium: whether the value still arrives: `arriving`, `quiet` or `stopped`, and the last day with it,
  from Matomo's daily reports of the last 14 days; `withArrival=0` leaves them out; in a row of another type with `typos`
  they are about the values that cost points, `typos_arrival` and `typos_last_seen` are about the typos), `accept` (the values an admin can
  mark as correct with `acceptValues`, the `typos` among them), `counted_together` (with Feinwerk Campaign Manager 5.7.0 or newer: the campaign
  under which someone there put all these spellings together), `can_count_together` (1 for users with write access where
  spellings that differ only in spaces, hyphens, underscores or dots or in one letter can still be put together there: its
  `getQualityIssues` suggests the campaign, `addCampaignSpellings` adds the others) and `segment`. `findingType` filters by type (comma separated; `similar`: every row with `typos`; `new`: every row that was not there in the
  previous period, whatever its type; none where that period had no campaign visits that could be checked). A comparison of
  periods or segments (`compare=1`) is ignored: the findings of the period requested only.
- `FeinwerkCampaignScore.getCorrections`: one row per value to fix with field, type, visits and suggestion.
- `FeinwerkCampaignScore.getConvention`: the clean values as a starting convention (format
  `feinwerk-campaign-convention`, version 1).
- `FeinwerkCampaignScore.getScoresForAllSites`: score, campaign visits and findings of every website you can view (at
  most 100, those with the most visits), for one day, week, month or year (`period`, `date`, `segment`); the website with
  the most `unclean_visits` (campaign visits with a value to correct) stands first; with
  `withPreviousPeriod=1` also `previous_score`, `score_change` and `new_findings_points` (what the findings cost that were
  not there in the previous period).
- `FeinwerkCampaignScore.getRules`: the rules a website is checked by (`idSite` only): `separator`, `name_pattern` and
  `mediums`, each with its `value` and its `source` (`website`, `all_websites` or `default`; for the mediums also `kinds`:
  whether kinds such as `paid_social` count, too), the `additional_mediums` and `accepted_values` of the website, and whether `source_aliases`, `typo_hints` and `numeric_names` (campaign names
  without letters are findings, unless the name pattern allows only IDs) are on.
- `FeinwerkCampaignScore.acceptValues`: accepts values for a website (`idSite`, `values`, one per line); admins of the
  website only. With `period`, `date` and optional `segment` it also reports `score` and `score_after` of that period.
- `FeinwerkCampaignScore.removeAcceptedValues`: takes accepted values back (`idSite`, `values`, one per line); admins of
  the website only. With `period`, `date` and optional `segment` it also reports `score` and `score_after`.
- `FeinwerkCampaignScore.addUsualMediums` and `removeUsualMediums`: add mediums to a website's usual mediums or take
  them back (`idSite`, `values`; stored in the clean spelling, Facebook Ads becomes facebook-ads); admins of the website
  only. `addUsualMediums` with `period`, `date` and optional `segment` also reports `score` and `score_after` of that
  period.
- `FeinwerkCampaignScore.useIdPattern`: sets the website's pattern for campaign names to `^[0-9]+$`, for teams that
  name every campaign by ID (`idSite`; with `dryRun=1`, `period`, `date` and optional `segment` it only reports
  `score`, `score_with_id_pattern` (0 to 100), `id_names`, how many campaign names the pattern makes clean, and
  `outside_pattern`, the campaign names that would turn into findings: their number, visits and the three most
  visited); admins of the website only. A pattern of the team's
  own in force (the website's or the one for all websites) is never replaced: HTTP 400 naming it.
- `FeinwerkCampaignScore.removeNamePattern`: removes the website's own pattern for campaign names, the way back from
  `useIdPattern` (`idSite`; with `dryRun=1`, `period`, `date` and optional `segment` it only reports `score` and
  `score_without_pattern` of that period, 0 to 100, and `name_pattern`, the pattern for all websites that then
  applies); admins of the website only. A website without a pattern of its own answers with HTTP 400 naming `idSite`.
- `FeinwerkCampaignScore.addEmailReport`: sends the user the score and the findings by email (`idSite`, `period` day,
  week or month, default week), as a Matomo email report; once per user and website. A drop of 5 points or more leads
  the email.

Unless noted otherwise they take `idSite` (one website), `period` (`day`, `week`, `month`, `year` or `range`), `date`
(`YYYY-MM-DD`, `today`, `yesterday`, a range `YYYY-MM-DD,YYYY-MM-DD`, or `lastN`/`previousN` for several periods) and
an optional `segment`, and need view access to the website. Wrong input answers with HTTP 400 and a message that names
the parameter and the allowed values.

Examples (add `&token_auth=...` or call them from within Matomo):

    index.php?module=API&method=FeinwerkCampaignScore.getScore&idSite=1&period=month&date=yesterday&format=json
    index.php?module=API&method=FeinwerkCampaignScore.getScore&idSite=1&period=week&date=last12&format=json
    index.php?module=API&method=FeinwerkCampaignScore.getFindings&idSite=1&period=month&date=yesterday&filter_limit=-1&format=json
    index.php?module=API&method=FeinwerkCampaignScore.getCorrections&idSite=1&period=month&date=yesterday&filter_limit=-1&format=csv
    index.php?module=API&method=FeinwerkCampaignScore.getConvention&idSite=1&period=month&date=yesterday&format=json
    index.php?module=API&method=FeinwerkCampaignScore.getScoresForAllSites&period=month&date=yesterday&format=json
    index.php?module=API&method=FeinwerkCampaignScore.getRules&idSite=1&format=json

Over HTTP Matomo returns at most 100 rows of a list unless you say otherwise: `filter_limit=-1` returns all rows,
`filter_limit` and `filter_offset` page through them (`getFindings`, `getCorrections`, `getScoresForAllSites`).

`acceptValues`, `removeAcceptedValues`, `addUsualMediums`, `removeUsualMediums`, `useIdPattern`, `removeNamePattern` and
`addEmailReport`
take POST only, for example `module=API&method=FeinwerkCampaignScore.acceptValues&idSite=1&values=e-mail&dryRun=1` in
the request body. With
`dryRun=1` (or `true`) they save nothing and only report what would change; `dryRun` takes only `1`, `0`, `true` or
`false`. They answer with the number of accepted values of the
website afterwards (`accepted`) and the values that changed: `added` and `already` (accepted before), or `removed` and
`not_found` (not accepted), and with a period `score` and `score_after` (0 to 100). Examples for the request body:

    module=API&method=FeinwerkCampaignScore.removeAcceptedValues&idSite=1&values=e-mail
    module=API&method=FeinwerkCampaignScore.addUsualMediums&idSite=1&values=Facebook Ads&dryRun=1&period=month&date=yesterday
    module=API&method=FeinwerkCampaignScore.removeUsualMediums&idSite=1&values=facebook-ads
    module=API&method=FeinwerkCampaignScore.useIdPattern&idSite=1&dryRun=1&period=month&date=yesterday
    module=API&method=FeinwerkCampaignScore.removeNamePattern&idSite=1&dryRun=1&period=month&date=yesterday
    module=API&method=FeinwerkCampaignScore.addEmailReport&idSite=1&period=week

The settings themselves are Matomo settings of the plugin `FeinwerkCampaignScore`: a website's with
`SitesManager.updateSite` (`settingValues[FeinwerkCampaignScore][0][name]=separator` and `[value]=...`; the names are
`separator`, `namePattern`, `mediums`, `extraMediums` and `accepted`), those for all websites with
`CorePluginsAdmin.setSystemSettings` (`mediums`, `separator`, `namePattern`, `sourceAliases`, `typoHints`,
`numericNames`). `setSystemSettings` needs Matomo's password confirmation (`passwordConfirmation`), `updateSite` does
not.

**Send six of the website's own settings along with every `updateSite` call.** Matomo empties them when they are missing
from the call: `excludedIps`, `excludedQueryParameters`, `excludedUserAgents`, `excludedReferrers`,
`searchKeywordParameters` and `searchCategoryParameters`. Read their present values first with
`SitesManager.getSiteFromId` (there: `excluded_ips`, `excluded_parameters`, `excluded_user_agents`,
`excluded_referrers`, `sitesearch_keyword_parameters`, `sitesearch_category_parameters`) and send them back unchanged;
those that are empty can be left out. The plugin's settings that you leave out keep their values:

    curl -X POST https://matomo.example/index.php -d module=API -d format=json -d method=SitesManager.updateSite \
      -d idSite=1 -d token_auth=YOUR_TOKEN \
      --data-urlencode 'excludedIps=PRESENT_VALUE' --data-urlencode 'excludedQueryParameters=PRESENT_VALUE' \
      --data-urlencode 'excludedUserAgents=PRESENT_VALUE' --data-urlencode 'excludedReferrers=PRESENT_VALUE' \
      --data-urlencode 'searchKeywordParameters=PRESENT_VALUE' --data-urlencode 'searchCategoryParameters=PRESENT_VALUE' \
      -d 'settingValues[FeinwerkCampaignScore][0][name]=separator' -d 'settingValues[FeinwerkCampaignScore][0][value]=-'

## Privacy features

- Campaign Score reads only Matomo's archived reports through Matomo's own API. It never reads the raw visit data, and
  it sees no visitor, IP address or user ID.
- It stores only its settings and the values admins accept, in Matomo's settings tables. It has no tables of its own.
- Campaign values that Matomo masks (privacy setting for campaign parameters) stay masked: they are counted but never
  shown or checked.
- The correction list and the naming convention export are files you download. They hold campaign values and visit
  counts, nothing about visitors, and are not sent anywhere.
- Nothing leaves your Matomo except the optional feedback vote described below, sent by your Matomo server.
- Notes on other Feinwerk offers are part of the plugin, load nothing from outside and are shown only to admins and
  super users; see "Tips from Feinwerk" for how to switch them off.

## Feedback and support

Below the findings and in the dashboard widget you can tell us whether the report helps you (thumbs up or down). Your
Matomo server sends the answer to Feinwerk together with the plugin and Matomo version, the browser family and version
and the language of Matomo, nothing about you, your website or your visitors. To switch it off, add to
`config/config.ini.php`:

    [FeinwerkCampaignScore]
    feedback = 0

With `enable_internet_features = 0` in Matomo's `[General]` section nothing is sent either, and the question is not
shown. "Support" opens the Feinwerk contact form in a new tab.

## Tips from Feinwerk

The plugin shows short tips on other Feinwerk offers, for example Feinwerk Campaigns or Matomo hosting. Only users with
admin access to at least one website and super users see them, and only in Matomo's interface: never in exports, API
results, email reports or embedded widgets. You see at most one tip per place and page:

- beside the score card on the report page, a short guide to Feinwerk Campaigns (why, export the convention, upload
  it, build clean links). Its "×" empties the place for 30 days, and the score card takes the whole width; after that
  the paid Feinwerk plugins this Matomo does not have yet follow in the same place, one at a time, and each "×" again
  empties the place for 30 days. Super users open them in the Feinwerk Plugins screen of their Matomo
  (Feinwerk Marketplace Connector 5.5.0 or newer); admins, and everyone without the connector, get the plugin's page on
  plugins.feinwerk.io in a new tab. Where a free trial of the plugin can start in your Matomo, the tip names it
  (connector 5.16.0 or newer). Without the connector the plugin uses a list it ships itself (no prices, nothing
  loaded),
- one link to Feinwerk Campaigns under the findings of Campaign Score,
- one small card in the dashboard widget Campaign Score,
- one banner on the start page of Matomo's administration,
- one box at the end of the Campaigns, Ecommerce overview and Goals overview reports. Where a free trial of the plugin it
  names can start in your Matomo, the box says so and takes super users to the Feinwerk Plugins screen.

A tip for a Feinwerk plugin you already have installed is not shown. "×" hides a tip for 30 days in your browser. The
tips are part of the plugin: nothing is loaded from outside and nothing is sent. Links open feinwerk.io pages in a new
tab and carry only the campaign parameters `mtm_campaign`, `mtm_source` and `mtm_content`.

To switch the tips off for this plugin, add to `config/config.ini.php`:

    [FeinwerkCampaignScore]
    promotions = 0

The same line in the section `[FeinwerkMarketplaceConnector]` switches them off for all Feinwerk plugins. Recent
versions of the Feinwerk Marketplace Connector (on the Matomo Marketplace) also have the setting "Show notes on other
Feinwerk offers".

In Matomo for WordPress the plugin recommends no paid Feinwerk plugins: they cannot be installed there yet.

### Installing the Feinwerk Connector

While the free Feinwerk Marketplace Connector is not active, super users find **Administration → Feinwerk Plugins →
Install Feinwerk Connector**. One click installs and activates it from Matomo's Marketplace, after Matomo's usual
password check. Where Matomo cannot install plugins itself (for example without internet access or with plugin
installs switched off), the page explains the manual way; in Matomo for WordPress it leads to the Marketplace in
WordPress. This entry is not a tip, so `promotions = 0` leaves it in place. To remove it for all Feinwerk plugins, add
to `config/config.ini.php`:

    [FeinwerkMarketplaceConnector]
    connector_installer = 0

The same line in `[FeinwerkCampaignScore]` removes only Campaign Score's entry; another Feinwerk plugin may then show it.

## License

GPL v3 or later, see `LICENSE`.

## Author

Peter Boehlke, [Feinwerk.io](https://feinwerk.io) · support@feinwerk.io
