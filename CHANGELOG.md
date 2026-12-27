# Changelog

## 5.68.0

- Page that installs the Feinwerk Connector: when the download brings no file, the installation stops with a message, and the page shows how to install the connector by hand.
- Page that installs the Feinwerk Connector: only one installation runs at a time. A second click, for example after the page was loaded again, waits for the first one and then opens the connector. Until now two installations could disturb each other.
- Page that installs the Feinwerk Connector: when an installation fails, the page offers to install again instead of activating files that may be incomplete. Nothing is installed into a linked folder or a git checkout any more, so the files there are kept.

## 5.67.0

- Page that installs the Feinwerk Connector: an installation that fails while its files are copied, for example because the disk is full, no longer leaves half a connector behind. Activated, such a half connector could stop every page of Matomo, the sign-in included. "Activate" now shows only when the connector's files are there.
- Page that installs the Feinwerk Connector: after a failed installation Matomo's message stands on its own line, the last step by hand links to the plugins page, and a note names the connection the connector needs.

## 5.66.0

- Email report: "Still to fix" is as short as "Why it changed": "5 of 6" as the value, "Findings that cost points" in small under the name, in the PDF behind it. Where none of them still arrives: "nothing" and "✓ none of the 5 findings still arrives".
- Email report (HTML): the arrow stays with its suggestion and the dots with the words before them where a line breaks.
- Page that installs the Feinwerk Connector: after a failed installation, for example behind a firewall, it says so in your language, offers "Try again" and shows the steps by hand. An installation that stopped halfway can be repeated. The copy button keeps the keyboard focus and covers nothing on phones and tablets.

## 5.65.0

- Email report (HTML) on phones: nothing in the sections of Campaign Score is cut off at the right any more from 320 pixels on. Long campaign names and long field names break where there is no room for them.
- Email report: "Why it changed" stands in small under its name, with the whole change in points beside it, as in the PDF. A single reason no longer repeats that number.
- Email report: a finding names its field only where that says something, as in the findings table: "Unusual medium", no longer "Unusual medium (Campaign medium)".

## 5.64.0

- Email report: "Why it changed" says where the only cause of a lower score no longer arrives, as the score card does: "crm (Campaign medium) is new -9 · ✓ no longer arriving". It leaves that out where "Still to fix" already says that nothing arrives any more.
- Email report (HTML): the suggested value is as dark as the value itself, and "no longer arriving" is green with its check mark, in one piece.
- Score card in a very narrow place: long field names break, so the number of findings beside the bars stays in view.

## 5.63.0

- Email report: each finding shows its value first, its problem and suggestion on a second, smaller line. That a value still arrives is no longer said, almost every one does; the exceptions are, for example "no longer arriving".
- The line under the score says "no longer arriving" with the green check mark of the findings table: "crm (Campaign medium) is new -9 · ✓ no longer arriving".
- Page that installs the Feinwerk Connector: after a failed installation the message has the keyboard focus, so screen readers read it out.

## 5.62.0

- Email report: long names break at their underscores, so the columns with visits and points stay in view on a phone.
- The line under the score says when the value it names no longer arrives: "crm (Campaign medium) is new -9, no longer arriving". Nothing is left to fix there.
- Page that installs the Feinwerk Connector: a copy button on the console command, and errors are read out by screen readers.

## 5.61.0

- An email report with only the findings says "No findings, all campaign visits are clean" on a clean website, no longer "There is no data for this report."
- The line under the score names the field of a source or medium: "crm (Campaign medium) is new", also in the email report. Its points stay beside the last word where a long name takes two lines.
- Adding several mediums to the usual ones at once: the confirmation speaks of all of them.

## 5.60.0

- After "Add to usual mediums" a line above the findings says so: "facebook-ads now counts as a usual medium of this website.", with "Take back" beside it. It shows on the page that follows the click; later the website settings list the medium.
- After "Take back" the keyboard focus stands on the first button of the findings, no longer at the top of the page.
- "Take back" above the findings: its focus ring no longer covers the link on the next line.

## 5.59.0

- "Add to usual mediums": the confirmation says what it does to the score: "Campaign Score of this period afterwards: 74% (now 67%)." Where the campaign links write the medium in another spelling, it says that the score rises only once they use the clean one.
- "Not a typo": the confirmation asks whether the value is spelled correctly, so its button answers the question.
- After marking a single value as correct, the keyboard focus stands on "Take back", as after marking several at once.
- Score card over the whole width: "Go to the finding" stands beside its sentence, and the space below the card is the same for all users.
- API: `addUsualMediums` takes `period`, `date` and `segment` and then reports `score` and `score_after` of that period.

## 5.58.0

- Report page: where the score card has the whole width (users with view access, or after hiding the guide to Feinwerk Campaigns), the score stands at the left and what it means at the right, so the findings start higher.
- "Mark as correct": the confirmation for one value says what it does to the score: "Campaign Score of this period afterwards: 74% (now 67%)." It names the one way to take it back.
- "Not a typo": where a possible typo stands alone in its row, the button in the confirmation has the same name.
- "Export as naming convention for Feinwerk Campaigns" is shown to admins only.

## 5.57.0

- Email report: the heading also shows a rise of 5 points or more: "Campaign Score: 83% (+5)".
- Email report: a clean website says so: "No findings, all campaign visits are clean", in place of "There is no data for this report."
- Email report: "Still to fix" says in words when nothing is left: "nothing, it no longer arrives", in place of "0 of 1 that costs points".
- Email report: a previous period with a score of 0% is no longer left out.
- All websites, in narrow columns and on phones: a shorter name for one order: "Most visits first".

## 5.56.0

- All websites, in narrow columns and on phones: "Largest fall first" can be chosen right away; it compares with the previous period and sorts in one step.
- All websites: the choice of the order is a whole phrase: "Lowest score first", "Most unclean visits first", "A to Z".
- Email report: "Why it changed" names what made the change of the score, as the score card does: "new year deals! is new -26 · 4711 gone +17".
- Email report: the score, the previous period and the clean shares read in whole percent, as on the score card; CSV and TSV keep the decimal.
- Email report: a finding names each spelling once: "newsleter-january · Possible typo (Campaign name) → newsletter-january".
- Email report: a period before Marketing Campaigns Reporting was activated no longer reads "Clean sources: 0%".
- Score widget: a website without any finding no longer shows an empty list under its score.

## 5.55.0

- All websites, in narrow columns and on phones: "Sort by" says which website comes first: "lowest score", "largest fall", "most unclean visits".
- All websites: while the previous period is read for the comparison, the link itself says so, and the list below stays in place.
- Score card and score widget: a single fixed finding shows what it became, too: "newsleter-january → newsletter-january fixed", also for a source, a medium or another field.
- All websites, compared with the previous period: in very narrow columns the change no longer covers the end of "all clean".
- Score card and score widget: the long name of a fixed finding stays within a very narrow widget, and names break after an underscore.

## 5.54.0

- Score card and score widget: an arrow shows that the number of findings that are fixed or gone opens their names; the fixed ones stand there with what they became: "winter_sale → winter-sale".
- Score card and score widget: a single new or fixed finding has its name in the line: "new year deals! is new -33", "newsleter-january fixed since the previous period".
- Score card: the name in the next step stands out, and for a single finding the button says "Go to the finding".
- All websites, in narrow columns and on phones: with four websites or more the order can be chosen above the list ("Sort by"), as with the column headings of the wide table.
- API `getScore`: the findings in `fixed_list` have `suggestion`, the clean spelling that is in use now.

## 5.53.0

- Score card and score widget: a click on the number of findings that are fixed or gone shows which ones they were.
- Score card and score widget: the line under the change says what a finding costs more or less of: "4711 costs fewer points +11".
- Score card: where one finding with a short name is left to fix, the next step names it: "Fixing new year deals! brings up to +7.4 points."
- All websites: a click on a column heading sorts by it, for example by the change to the previous period; a second click turns the order round.
- All websites, in narrow columns and on phones: a website without unclean values says so ("444 visits, all clean"), and in a quarter of a dashboard the line is shorter ("73 of 1,023 unclean").
- Score card, score widget and findings: the button for campaign names that are only digits stands beside its sentence where both fit on one line, else under it.
- API `getScore`: `fixed_list` and `gone_list`, the findings that are fixed or gone since the previous period, each with its type, field and values.

## 5.52.0

- Score card and score widget: the line under the change names findings that are gone, for example with a campaign that ended: "3 findings gone +13 · 2 new findings -7 · the rest +4". Before, they were part of "the rest".
- Score card and score widget: a single finding has its name in a line of two parts, too: "winter sale fixed +7 · 4711 costs less +11".
- Score card and score widget: a click on "1 finding costs less now" marks the row of this finding for a moment.
- Score widget: where nothing that costs points arrives any more, it says so and links to all findings, without the list of the old ones.
- All websites: a column shows the visits with unclean values, by which the websites are sorted. In narrow columns and on phones: "21 of 403 visits unclean".
- All websites: in a narrow dashboard column, a website named like its domain (www.example.com) no longer pushes the score out of the widget.
- Findings: on phones and in narrow columns, the button for campaign names that are only digits stands on a line of its own.
- API `getScore`: `gone_findings` and `gone_findings_points`, the findings that are gone without counting as fixed, and `fixed_value` and `gone_value`, the value of a single one.

## 5.51.0

- Score card and score widget: where the score rose, the line under the change says why: "1 finding fixed +7 · 1 costs less +11". Where it fell in spite of fixed findings, the line counts these too.
- Score card and score widget: where the change comes from a single finding from before, the line names it: "black friday 2026 costs more now".
- Findings: with a filter pressed whose findings no longer arrive, a line says so: what costs points here has not arrived in the last 7 days.
- Findings: the line about campaign names that are only digits shows with "All" and "Number only", no longer under filters for other findings.
- All websites: the website with the most visits with unclean values stands first, no longer the one with the most campaign visits.
- API `getScore`: `fixed_findings_points`, the points the fixed findings cost in the previous period. API `getScoresForAllSites`: `unclean_visits`, and the rows in that order.

## 5.50.0

- Findings: below the points of a finding stands what it cost in the previous period ("+5.2", "was +1.7"), where that changed by at least half a point.
- Score card and score widget: where the score fell because findings from before got worse, the line under the change says so: "1 finding costs more now -3". Its numbers have the colours of the change.
- Findings: with a filter pressed, a line says what fixing these findings brings together, for example "Fixing these 5 brings up to +13.1 points."
- All websites in narrow columns and on phones: the change stands under the score, so most rows take two lines instead of three.
- API `getFindings`: `previous_score_gain`, the points the same finding cost in the previous period.

## 5.49.0

- Score card and score widget: the line under the change adds up with it: "5 new findings -13 · the rest +2". So you see whether the score fell because of new values or whether the old ones changed.
- All websites compared with the previous period: a lower score is a link to its cause, the new findings of that website, or all of them where the findings from before got worse.
- Score widget: in the list "Top findings" the new ones carry the mark "new".
- A change of one point reads "+1 point" on the score card, too.
- All websites embedded in another page (Widgetize) no longer links into Matomo, as the score widget does not.
- API `getScoresForAllSites` with `withPreviousPeriod=1`: `new_findings_points` says how many points the findings cost that were not there in the previous period.

## 5.48.0

- Score card and score widget: where the score changed, a line says what is new, for example "5 new findings cost 13.2 points". The link leads straight to these findings, also from a dashboard, and a new filter "New" stands above the table.
- API `getFindings`: `findingType=new` returns the findings that were not there in the previous period, whatever their type.
- Findings in wide tables: the column "Value" shows only the spellings to change; the clean one stands in the column "Suggestion", with its tick and its visits.
- Long campaign names break after an underscore instead of within a word.
- A campaign name selected in the findings is copied without the mark "new" before it.
- Findings no longer say "still arriving" in every row: only values last seen some days ago, or not arriving any more, carry a note.
- All websites: with up to ten websites and few campaign names the table shows the change to the previous period without a click. With more of them, with a segment, or where Matomo archives reports when they are viewed, the link stays.
- All websites compared with the previous period: in narrow columns a website without an earlier score says so.
- A search in the findings without a hit says "No matches."

## 5.47.0

- All websites: the comparison says with what ("Compared with October 2026"), and it says so when there is nothing to compare. In the table, a website that had no score in the previous period shows "-".
- All websites: up to about 500 pixels the table is a calm list of two lines per website, before and after the comparison.
- Score widget: each spelling stands there once, the clean one behind the arrow with its visits: "winter sale (18), winter_sale (12) → winter-sale (90)".
- Findings in narrow columns and on phones: the filter buttons go while all findings are in view anyway, so the first finding moves up. They are back with a second page, a filter or a search.
- Findings with several spellings of a campaign name: where only the spellings to change share one source and medium, the row says "Other spellings in: newsletter / email" instead of repeating the long names. API `getFindings`: `one_place_to_change` is 1 for these rows.
- Score card in the report: the checked fields are no longer listed again below the three bars that name them.
- Findings in wide tables: the advice in the column "Suggestion" looks like a suggestion, not small and grey.

## 5.46.0

- Findings with several spellings of a campaign name: "Found in" names source and medium once where all of them share it, instead of repeating the long names. API `getFindings`: `one_place` is 1 for these rows.
- All websites compared with the previous period: the change has its own column, and in narrow columns it stands under the website's name ("-11 points"), so all scores are in line.
- Findings in narrow columns and on phones: where a finding has no button, for example for users with view access, the advice stands right after the problem: "Number only → Use a readable campaign name".
- Score widget: one sentence after the findings says what is checked and what the free plugin Marketing Campaigns Reporting adds, instead of two texts in two places.

## 5.45.0

- Findings in narrow columns and on phones are mostly about a quarter shorter: the suggestion under a value goes where the clean spelling with its tick shows it already, and the button stands beside the problem where both fit. Screen readers still read the suggestion.
- All websites in narrow columns: the small line with the campaign visits and the findings uses the whole width.
- All websites compared with the previous period: an unchanged score reads "±0" instead of a "0" without a sign.
- Score widget: "Show all 7 findings" stands directly under the list and names their number.
- Score card in the report: one sentence instead of two says what is checked and what Marketing Campaigns Reporting adds.

## 5.44.0

- Findings, also in the score widget on the dashboard: the field is named only where it is not the campaign name and the problem does not say it already, and always for a missing value. In narrow columns most findings take one line less.
- German: the problem "Format" is called the same as in the other languages, so it is no longer mistaken for "Schreibvarianten".
- In narrow columns no dot is left at the end of a line, neither in the findings nor in the list of all websites.
- The plugin's own links and text buttons, such as "Download correction list", are easier to click and tap.
- The feedback row and the link below the findings start and end in line with the table, and the heading "Suggestion" stands in line with its column.

## 5.43.0

- Requires Matomo 5.12 or later. On an older Matomo 5, version 5.42.0 keeps working; update Matomo to get newer versions.
- Narrow dashboard columns: the icon under the mouse no longer covers the end of a value, such as a campaign name made of digits.
- Documentation: a warning for changing website settings with `SitesManager.updateSite`. Matomo empties six of the website's own settings, such as the excluded IP addresses, when they are missing from the call; the README shows how to keep them, and the API description of `getRules` names them.
- The grey text in the Feinwerk logo is easier to read in dark mode.
- The recommendations of paid Feinwerk plugins include the new plugin AI & SEO Insights.
- Feedback row and recommendations: the thumbs and links are easier to tap, the links show a clear focus ring for the keyboard, and Matomo's tooltip closes after a vote.
- On phones and in narrow dashboard columns the text of the recommendation is no longer cut.
- Findings in narrow columns: a value that moves to the line below the mark "new" starts in line with it.

## 5.42.0

- "Not a typo" opens the same list as "Mark as correct", with the possible typo ticked, so the other spellings of the row can be marked there, too, also with the keyboard. The icon for it under the mouse is gone.
- Phones and narrow dashboard columns: long names without a hyphen or a space break, also where the row says in which campaigns a value occurs, so the points stay in view.
- Where a value no longer arrives, the button in its row is grey.
- The link to Feinwerk Campaign Manager reads "Count together", which keeps the rows shorter. Its tooltip says where it leads.
- The list of values to mark as correct gives a reason they share once, above the values.
- Feedback under the reports: after a thumb down, "Write to us" is itself the link to the support. In dark mode the frame around the thumbs and links in focus is easier to see.

## 5.41.0

- Once you have marked a spelling as correct, the other spellings of the same value get it as their suggestion. Where a clean spelling is in use with as many visits or more, that one stays the suggestion. Marking a value never lowers the score.
- Possible typos: a spelling marked as correct counts with its visits when Campaign Score decides which of two similar values is the common one, and a value marked as correct is never called the typo of another one.
- "Mark as correct" is now a visible button in the rows of the findings, also for the keyboard, instead of an icon that shows under the mouse only. Where only a possible typo is left to check, the button still reads "Not a typo".
- The dialog that lets you tick the correct values of a row says of each value why it is there: another spelling or a possible typo, and of which value.
- In narrow dashboard widgets the icon of a row no longer covers its first spelling. The links of a row stand side by side where they fit.

## 5.40.0

- "Mark as correct" in a row with several values: you tick the ones that are correct for the website, so single spelling variants can be marked, too. A possible typo beside other spellings comes first and is ticked alone.
- Where only a possible typo is left to check, because the row has no other finding or its other spellings no longer arrive, the row has a visible button "Not a typo", also for the keyboard.
- The icons that show when the mouse is over a row no longer cover its spellings in wide tables: the value column is a little wider. Very long names break instead of making the page wider than the window.
- In very narrow dashboard columns the points stay in view while the mouse is over the findings.
- The HTML email names a possible typo once, with the day it was last seen. The score widget gives this day, too, where it lists such a row.
- French and Spanish: the note on when a possible typo was last seen has the right gender.
- After closing "Mark as correct" the keyboard focus goes back to the row also where the dialog was opened with the row's icon and the row has a button or a link.

## 5.39.0

- One campaign, one row: a possible typo now stands in the row of the finding on the name it is close to, beside its spelling variants, and several possible typos of one name share a row. Score and points stay as they are, a possible typo costs none. The filter shows such a row under both types; the counts of findings, also in the weekly email, count it once. "Mark as correct" in such a row asks about the possible typo first, alone.
- The possible typo stands out in such a row: outlined, with a question mark. The score widget and the HTML email name it beside its value.
- Once the spelling variants of such a row no longer arrive, it counts as done. If the possible typo may still arrive, the row says when it was last seen.
- API `getFindings`: rows with possible typos have the new list `typos`, in rows of another type with `typos_arrival` and `typos_last_seen` beside `arrival` and `last_seen`. Where a name has another finding with the same suggestion, too, its possible typo is no row of type `similar` any more but one of the `values` of that finding, counted in `nb_visits` and `nb_conversions`; `findingType=similar` returns every row with possible typos. `getCorrections` still has a row for each value.
- In wide tables the conversions of all spellings stand at the end of the line under the value instead of on a line of their own.
- Cancel in the plugin's confirmations changes its colour under the mouse again, also while it has the focus.

## 5.38.0

- The link "Count together in Campaign Manager" also shows under a possible typo, where the names differ in one letter: Feinwerk Campaign Manager can put these together, too.
- In wide tables this link stands under the suggestion, where the other buttons are, and "new" stands in the line of the spellings: the rows take less room.
- The link and the note that spellings are counted together open Campaign Manager's page Data quality at the group in question. This needs a version of Campaign Manager newer than 5.7.0; that one opens the page at its top.
- In the plugin's confirmations the action is the filled button and Cancel stands outlined beside it. On phones both buttons are as wide as the dialog.
- On phones the link to Campaign Manager is easier to hit with a finger.
- The thanks after a thumb down is shorter, so it fits a phone. After a vote by keyboard the focus goes on to the support link, and the support icon is easier to hit with a finger.

## 5.37.0

- Where the spellings of a campaign name differ only in spaces, hyphens, underscores or dots and nobody has put them together in Feinwerk Campaign Manager (5.7.0 or newer) yet, users with write access see the link "Count together in Campaign Manager" under them. It opens the page Data quality there. That works for past days too, while corrected links only change new visits. The API returns `can_count_together`.
- The note that spellings are counted together in Campaign Manager leads to that page, too.
- The email report says what its number counts, "Still to fix: 2 of 5 that cost points", and this line comes first in its section. CSV and TSV keep their columns and their order.
- With the keyboard: the focus ring of the plugin's links no longer covers their first and last letter.

## 5.36.0

- Where someone has put all spellings of a finding together as one campaign in Feinwerk Campaign Manager (5.7.0 or newer), the findings table says so under the value: "Counted together in Campaign Manager, still apart in Matomo's reports". The score and the points stay as they are, because Matomo's own reports still tell the spellings apart. The API returns the campaign as `counted_together`.
- The email report says what is still to fix, for example "Still to fix: 2 of 5". "0 of 5" means that none of the findings that cost points in the period arrives any more. On a website without campaign visits in the last 7 days the line is missing, because nothing can be told there. The API method getScore returns both numbers (`open_findings`, `point_findings`), also as metrics of the report.
- On French, Spanish and Italian screens the banner on a paid Feinwerk plugin beside the score card describes the plugin in that language, no longer in English.
- That banner has its content centred beside a tall score card instead of an empty lower half, and its description is no longer cut in the middle on phones.
- The icons that appear on a finding under the mouse no longer cover the ends of the lines below them.
- The thanks after a vote under a report has more room in narrow dashboard widgets; where it still does not fit, its tooltip shows all of it. The price of a free trial in a tip stays in one piece.

## 5.35.0

- The Campaign Score dashboard widget says, too, when nothing that costs points in the period has arrived in the last 7 days, so a low score beside green ticks explains itself, also for users who may only view.
- On phones and in narrow dashboard widgets "no longer arriving" stands on a line of its own in the findings table instead of breaking in the middle, and in wider tables every state of a value moves to the next line as a whole.
- Where a paid Feinwerk plugin recommended beside the score card or on the ecommerce overview can be tried for free in your Matomo, the tip names the trial to super users, with the price small beside or under it, and tells admins that their super user can start it (with Feinwerk Connector 5.16.0 or newer).
- After closing a banner beside the score card with the mouse, the next heading no longer gets a dotted frame. With the keyboard the frame stays.
- In very narrow dashboard widgets the feedback row asks a short question that fits instead of one cut after its first letters, and shows the support link as its icon.

## 5.34.0

- Where none of the values that cost points in the period shown has arrived in the last 7 days, for example in a past month, the score card says so instead of leaving a low score without a next step, and that these findings leave nothing to fix where none of them is open.
- A value that stopped arriving reads "not since Nov 9, 2026" instead of "last seen Nov 9, 2026", in the table, the widget and the email, so it is told apart from one that may still arrive.
- The findings table shows the points of findings whose value stopped arriving in grey, below those that still cost points.
- A finding whose value stopped arriving no longer says what to do about it: the advice goes, and "Mark as correct" stays as a plain link.
- In the score widget "no longer arriving" stands on a line of its own.
- A finding with several spellings shows only their conversions together ("Together 14 conversions"); the visits stand beside it already.

## 5.33.0

- In narrow dashboard columns (under 240 pixels, for example three columns on a tablet or four on a small laptop) the Campaign Score widget shows the largest finding only and leaves out the note on Marketing Campaigns Reporting, so it is about a quarter shorter. "Show all findings" leads to the others.
- In the same columns the findings widget keeps the points in view beside each value, without scrolling sideways, and breaks campaign values at their hyphens where possible.
- With a single finding the heading above it in the Campaign Score widget reads "Top finding".
- Possible typos: campaigns that differ in a short word on purpose, such as a month, a language, an audience or a variant ("newsletter-juni" and "newsletter-juli", "sale-de" and "sale-fr"), are no longer called typos of each other, and the naming convention export keeps all of them. A longer word with one letter wrong or two letters swapped, such as "newsleter-november", stays a hint.
- Under a segment without campaign visits the empty score card no longer looks through the whole year: Matomo processes a segment when a page asks for it, which could take long on large websites. It looks at the month as before, then at all visits.
- Mediums such as "paid_social", "shorts-video" or "web-push" count as usual now, by the same rules as in Feinwerk Channel Grouping, as long as the list of usual mediums still holds the default list, also with mediums you added. The score rises where campaigns use them. Any other list stays strict.
- A listed medium in another spelling gets a suggestion, for example "social-media" for "social_media".
- A finding with several spellings shows what the campaign brought in all of them together, for example "Together 112 visits and 14 conversions", where Matomo's campaign report splits them. The API returns the conversions of every finding (`nb_conversions`).
- Each finding about a campaign name, source or medium says whether its value still arrives: "still arriving", "last seen Nov 9, 2026" or "no longer arriving". A corrected link shows within days instead of at the end of the period. Findings not seen for seven days move below those that still cost points, also in the weekly email, and the score card no longer counts them as to be fixed. The API returns `arrival` and `last_seen`.
- In narrow dashboard columns the findings widget leaves out the filter buttons where all findings stand below them anyway.
- Where Feinwerk Campaign Manager is connected to Feinwerk Campaigns, Campaign Score no longer recommends Feinwerk Campaigns. Beside the score only the steps to export and upload the naming convention stay. Without the plugin, the link under the findings leads to the free Feinwerk Campaign Manager.
- Shorter French, Spanish and Italian labels in the settings, so they stay on one line on phones.

## 5.32.0

- Under a segment without campaign visits, where all visits of the period have them, the empty score card says that the selected segment has none and shows the score of all visits ("All visits: 67%") with a link to them, instead of the hint about campaign links. This also holds for a date range.
- A score's colour and verdict follow the score as shown: 69.6% reads "70%" and is no longer called poor (score card, its target line and the all-websites table).
- In a narrow dashboard widget long words of the empty card's sentence break at a syllable.
- Under a segment where all visits have no campaign visits in the period either, the empty score card shows what it shows without the segment, for example "Week of Nov 16, 2026, all visits: 57%", and its link leaves the segment.
- The change to the previous period and the fixed findings stand under the score, before the line with the campaign visits.
- Where the empty score card names the target period and its score, its button says only "Show".
- The report page's score card lists the downloads and the email report in one order, with and without the guide beside it.
- "Go to the findings" stands on a line of its own under its sentence in the score card.
- The empty score card shows the score of the period it leads to in its level's colour, and screen readers read it with the link.
- The empty dashboard widget leaves out the note on Marketing Campaigns Reporting, as the report page does.
- The findings API (`getFindings`) ignores a comparison of periods or segments, so an export while comparing holds the findings of the period shown only.

## 5.31.0

- Without the guide beside it (view-only users, promotions off) the report page's score card shows the score as large as beside the guide.
- Where the empty score card shows the score of the period it leads to, it leaves out the hint about mtm_ and utm_ parameters: the website has campaign visits. A year there reads "Year 2026: 69%". The link to the whole month or year of the date shown, and to this or last year, also comes with that period's score now ("October 2026: 100%").
- Comparing periods: the findings table shows the period shown only, with Matomo's note that it does not compare. Its rows are matched by their spellings, which differ between periods, so the compared period read 0 visits and points.

## 5.30.0

- The weekly email's heading gives the score first where there is one and, after a drop of 5 points or more, the change beside it: "Campaign Score: 66.7% (-11)"; the section still leads the email then. The score's row under it goes in both cases. CSV and TSV attachments keep every column.
- The empty score card also names the score of the period it leads to, where it is known, for example "November 2026: 67%" above "Show November 2026": the answer without a click, on the dashboard and on the report page.
- On the report page the score card has one layout at every width and with or without the small line, also for view-only users and without the guide beside it: the score with its line in the first row, the text below, both starting at the same place in a column in the middle of the card.

## 5.29.0

- Comparing periods: "Campaign Score over time" and the API show the score of every compared period instead of 0 %, and the graph leaves a gap where a period has no score, as it does without a comparison, also where one range has fewer periods than the other (30 days against 31). The extra periods of a longer compared range have no point. The API's score row carries the label campaign_score, by which Matomo finds it.
- An empty score card leads to the latest period with a score up to today in the unit shown (one of the last eight; where the year shown has campaign visits, only within that year) before the whole year; a day view without such a day goes to the latest of the last eight months with a score. Its link names the period it leads to, for example "Show November 2026" instead of "Show the last period with campaign visits".
- The small line beside the score shows from three periods with a score on (two read as a lone dash), starts at the first period with a score and spans its whole width, and stays beside the score on narrow screens, getting shorter instead of moving to a line of its own.
- The weekly email's score section says each number once: no "Campaign Score" row under a heading that already gives the score, and without Marketing Campaigns Reporting no "Clean campaign names" row, which is the score again. CSV and TSV attachments keep every column.
- The weekly email's alert heading is short enough for one line in a 600 pixel reading pane in every language: "Campaign Score: -11 points" instead of "Campaign Score fell by 11 points".
- On the dashboard, the empty score card's link to another period changes the dashboard's period, as Matomo's period selector does, instead of opening the report page.
- "Campaign Score over time" shows Matomo's one line "There is no data for this report." where no period of its usual range has a score, instead of an empty grid. Where a user has chosen a limit under the graph, the graph and its limit stay, so the range can still be changed.

## 5.28.0

- The banner for the paid Feinwerk plugins shows nothing when the store has nothing left to recommend for this Matomo, instead of a built-in list, and takes turns among all of the store's recommendations (with a current Feinwerk Marketplace Connector).
- Quotation marks as each language writes them: «…» in Italian, and French with a no-break space inside the guillemets everywhere.
- The line above the feedback row uses Matomo's current border colour.
- An empty score card for a website that has campaign visits after the date shown leads to its latest period with campaign visits, or to this or last year, named with its number, when they are older; only a website without campaign visits in that time gets "Build a campaign link".
- Without Marketing Campaigns Reporting, the settings that take effect only with it no longer sit under a checkbox: they show, last and with a note, only where they hold a value of their own. No switch is stored for this any more.
- "Campaign Score over time" starts at the first period with campaign visits, or a little earlier at the next number of periods the limit under the graph offers, so a website that started with campaigns lately gets a line across the graph instead of a dash at its right edge; a limit chosen under the graph still applies.
- Beside the score card on screens from 1001 to 1250 pixels wide, the banner shows its picture as a small tile beside its title, with the text below across the full width, so it is no taller than at full width.
- The weekly email answers in its heading: "Campaign Score: 78.1 %". For a period without campaign visits that could be checked, Matomo's own "There is no data for this report." stands under the heading instead of a table that reads 0.

## 5.27.0

- Where room is short, "Campaign Score of all websites" is a list of two lines: the website with its score on the right, and a quiet line with its campaign visits and findings under the name. No column headers, so nothing is cut off in any language.
- Beside the score card on screens from 1001 to 1250 pixels wide, the banner shows its picture above the text, so the text gets the whole width.
- One note on Feinwerk Campaigns per page at every width: the link under the findings steps aside while the guide shows beside the score card too.
- The chosen filter chip of the findings is outlined in the colour of the plugin's primary buttons instead of filled.
- In a period without campaign visits where neither the month nor the year has any, the score card offers "Build a campaign link", which opens Matomo's Campaign URL Builder (not under a segment, which may be the reason).
- The score comes first: the note on Marketing Campaigns Reporting is one line in the score card instead of a box above the report.
- The website form refuses more than 500 campaign values marked as correct or more than 100 additional usual mediums, the same limits as the buttons and the API, and the two fields name their limit. Before, it saved longer lists, after which every "Mark as correct" failed; such a list can still be saved and shortened.
- Without Marketing Campaigns Reporting, the settings that take effect only with it (the mediums of the website form, the usual mediums and source aliases of the general settings) come last, under the checkbox "With Marketing Campaigns Reporting". It is ticked where such a setting already holds a value of its own. With the plugin the forms stay as they were.
- The weekly email names the problem and the suggestion of every finding ("black friday deals! · Format (Campaign name) → black-friday-deals") and shows its points with a plus, "-" where a finding brings none; the share of all visits makes room for them on phones. In a PDF a long value is shortened, so its problem and suggestion fit in current Matomo versions; CSV and TSV attachments keep the plain values. The score's section is called "Campaign Score" and has no graph any more: Matomo's email graph drew a period without campaign visits as 0 %.
- "Campaign Score over time" uses the whole scale from 0 to 100 %, so changes read in proportion and a score of 0 % no longer lies on the axis.

## 5.26.0

- With Marketing Campaigns Reporting, campaign visits that have a source or a medium but no campaign name count as missing a campaign name. Before, they were left out of the score, which could then look better than it was.
- The comparison with the previous period uses the right period for websites west of UTC, and for "today" and "yesterday" around midnight: before, it compared with one period too early, which also affected new and fixed findings, the score alert in the email report and the small score line of the dashboard widget. "Campaign Score of all websites" compares today and yesterday from the same day for every website.
- Typo hints are found much faster on websites with many campaign values; they look at the 1000 most visited values of a field.
- The line under Matomo's campaign names report reads only the period shown, which halves its work on every view of that report.
- "Campaign Score of all websites" with more than 100 websites reuses its choice of websites while the table is kept, instead of reading the visits of all websites again.
- With the trend, "Campaign Score of all websites" shows 0 for an unchanged score instead of an empty cell.
- The findings table and "Campaign Score of all websites" look at the page only when a findings table or a button of their own arrives, not on every change Matomo makes to its pages (for example when the pointer moves over a table row).
- A filter chip of the findings leaves the table as it was when its reload fails, and a second click waits for the first.
- After a failed attempt, "Show scores" and the button for the weekly email take the keyboard focus again.
- Embedded findings tables (Widgetize) no longer show buttons to mark values as correct, which cannot save there.
- The help texts of the findings, the score and the website setting for values marked as correct describe exactly what the plugin checks (keywords and content, all campaign fields, the visits that cannot be checked).
- The API refuses a preview period that is no period also when the date is missing, as its documentation says. The README lists an example for every method that saves and how to change the settings through the API.
- The naming convention export names the period that was read, also for today and yesterday; several periods are refused before anything is read.
- On tablets and in narrow windows too, the findings follow the score directly; the guide to Feinwerk Campaigns comes after them.
- Under the findings, the link to Feinwerk Campaigns steps aside while the guide follows directly, so one note on Feinwerk Campaigns shows at a time.
- Where room is short, "Campaign Score of all websites" shows the campaign visits as a line under each website's name, so the names stay readable.
- On a dashboard "Show scores" is a quiet outlined button while another widget there offers the click that raises the score.
- In a period without campaign visits the score card says so in large type and offers the month or year as a button where that period has campaign visits; the findings below no longer repeat it.
- The outlined buttons and filter chips of the plugin have a clearer frame in light and dark mode.
- The score alert of the email report is one short heading ("Campaign Score fell by 18 points"), which no longer runs into a second line; the score before and the new findings are rows of the table under it. In HTML and PDF emails the scores carry their percent sign.
- In the top findings of the Campaign Score widget, a finding that brings no points (a keyword variant) shows "-" instead of its visits, and "Fixing these ..." counts only the findings that bring points.
- In French emails "nouveau" and "(non défini)" take a no-break space before their colon.
- "Campaign Score of all websites" in a period without campaign visits shows no column headings until the websites are opened; the link that opens them starts at the left when it wraps.
- The Campaign Score widget says "No findings." in the words of the rest of the plugin.
- The script that shows banners looks at the page only when a banner arrives; banners and tip lines are no longer watched after they leave the page. The page that installs the Feinwerk Marketplace Connector checks only the connector's own folder.

## 5.25.0

- On phones the findings follow the score directly; the guide to Feinwerk Campaigns comes after them.
- On the report page "Show scores" for all websites is a quiet outlined button, so the button in the score card that raises the score stands out. On the dashboard it stays filled.
- Where room is short (narrow dashboard columns, phones), "Campaign Score of all websites" leaves out the campaign visits, so the table fits without scrolling sideways.
- In dark mode the focus rings on the plugin's own buttons and links use one light blue, which is easy to see on the dark background. The ring of the banner's button sits outside the button.
- After "Show scores" the loaded table shows no frame when the button was clicked with the mouse (it keeps one for the keyboard), and the loading note sits under the button without an indent.
- In French a colon, semicolon, exclamation or question mark stays on the line of the word before it (a no-break space before it).
- Tracking Advisor Pro joins the other paid Feinwerk plugins in the banners beside the score card (admins only, with the promotion switches).
- After a failed activation, the page that installs the Feinwerk Marketplace Connector offers "Activate" right away, and the admin menu shows the same state.

## 5.24.0

- The buttons for campaign names of digits only, their way back and "Go to the findings" in the score card carry the sentence of their line for screen readers, so the result is read where the keyboard focus lands.
- In the note of the Campaign Score widget, the name Marketing Campaigns Reporting is a link to the same place as the box above the report: super users go to where they install or activate the plugin, other users to its plugin page while it is not installed. Embedded widgets leave the note out.
- The filled buttons of the plugin ("Show scores" for all websites and the buttons on the page that installs the Feinwerk Marketplace Connector) use a darker shade of Matomo's colour with white text in light mode and dark text on Matomo's colour in dark mode, so their text is easy to read. Matomo's own buttons stay as they are.
- On tablets the findings table fits its card again in French and Spanish: the button for a single value moves under the offer, so the visits stay in view.

## 5.23.0

- Where the Campaign Score widget offers a click for campaign names of digits only, its button names the score the click reaches and the points line above the top findings is left out: one figure for the gain.
- In the Campaign Score widget the note on Marketing Campaigns Reporting stands after the findings and the line for IDs, so findings and action come first, also in narrow widgets.
- After "Mark all as correct", "Count IDs as intended" or their way back, the keyboard focus goes to the button that follows (the way back, or the offer again) instead of the top of the page, unless you have already moved on.
- The Campaign Score widget shows "Show all findings" only where there are findings.

## 5.22.0

- The Campaign Score dashboard widget shows its line for campaign names of digits only in one place, under its top findings, with the same sentence and button as the score card, also when the findings widget stands beside it.
- After "Mark all as correct" or "Count IDs as intended" in the Campaign Score widget, the widget itself offers the way back: "Remove" for the ID pattern, "Take back" where the values marked as correct are all campaign IDs.

## 5.21.0

- The button under the top findings of the Campaign Score widget now marks the campaign names of digits only as correct (or counts IDs as intended) after the same confirmation as in the findings widget, instead of scrolling to it.
- In narrow findings tables (dashboard widgets, phones) each finding reads value, problem and field, then its buttons; a suggestion stays right under the value.
- Uptime Monitor Pro joins the other paid Feinwerk plugins in the banners beside the score card (admins only, with the promotion switches).

## 5.20.0

- In the Campaign Score dashboard widget the line for campaign names of digits only stands under the top findings, and its button leads to "Mark all as correct" or "Count IDs as intended" in the findings widget beside it.
- "Go to the findings" also clears a filter or a search, so it always shows the findings it counts, by points from the first row, and marks them.

## 5.19.0

- Teams that name campaigns by ID see the button for all ID names once: in the report in the score card and in its findings, on the dashboard above the findings, where each finding keeps a quiet "Mark as correct" and no longer advises a readable name; the Campaign Score widget points to it.
- "Only this value" beside "Mark all", and "Mark as correct" beside "Count IDs as intended", are quiet text buttons, so each finding has one main action.
- "Go to the findings" shows the findings by points from the first row when they are sorted otherwise, then marks the counted ones; with a filter or a search it changes nothing.

## 5.18.0

- The findings the page's offer for IDs covers carry its button right in their row ("Mark all 3 as correct: 82%" or "Count IDs as intended: 100%"), with the same confirmation; "Only this value" beside "Mark all" marks a single value as correct, by keyboard too.
- "Go to the findings" in the score card marks the findings it counts for a moment with a bar at the row's edge, held without movement where the system asks for less motion.
- In the dashboard widget the top findings name the offer's button only where it sits in the findings widget next to it; where the widget shows the offer itself, they read "Number only (Campaign name)".

## 5.17.0

- The dashboard widget shows the way back after its own click, as the score card does: the website's ID pattern with Remove, or the values marked as correct (two or more, all of them IDs) with Take back. Where a findings widget on the same dashboard shows its own line, it stays quiet.
- On the report page the findings follow the score card directly; Campaign Score over time comes below them.
- Without the bars per field (without Marketing Campaigns Reporting), the score card names the next step: what fixing the top 3 findings brings, with a button that leads to the findings.
- Where the page offers a way for IDs, the "Number only" rows it covers name that button ("Count IDs as intended" or "Mark all 3 as correct") instead of advising a readable campaign name.
- Under a readable pattern for campaign names the score card and the dashboard widget also offer to mark all campaign names of digits only as correct, as the line above the findings does, so the widgets of a dashboard never advise differently.
- The dashboard widget shows whole points without a decimal ("+100 points").

## 5.16.0

- One way back on the report page, in the score card: where the website's own ID pattern is in force, the card shows it with Remove; where no pattern is in force and two or more values are marked as correct, all of them IDs, the card shows them with Take back. The line above the findings then keeps only its sentence and the link to the website settings.
- The dashboard widget also offers to mark all campaign names of digits only as correct on a website that also uses readable campaign names, with the score the click reaches; where a findings widget on the same dashboard asks already, it stays quiet.
- The "Mark all" button above the findings shows the score the click reaches, as in the score card.
- In the score card and in the dashboard widget the answer stands directly under the number of clean campaign visits.
- The confirmation of "Mark as correct" in a row names the way back: Take back in the Campaign Score report, or the website settings.
- "Mark all" leaves out spellings that share a finding with another spelling (such as 202611 beside 2026-11): the finding keeps its own button.
- French: the list in the confirmation for a single value marked as correct reads in the singular.

## 5.15.0

- Where the pattern for IDs raises the score, Campaign Score says so the same way everywhere: "Your 3 campaign names are IDs" with the score the click reaches on the button, above the findings and in the dashboard widget above its findings too.
- On a website that also uses readable campaign names, the score card offers to mark all campaign names of digits only as correct where numbers cause most of the missing points and marking them raises the score, with the score it reaches; the confirmation names the score before and after and lists the names with a lead-in. Under a readable pattern (the website's own or the one for all websites), the line above the findings offers the same.
- After the click the score card shows the website's ID pattern with Remove, where you acted. The line above the findings names the values marked as correct and takes them all back in one go, after a confirmation with the score before and after (also the values marked one by one earlier).
- Where the score card answers that the campaign names are IDs, the guide beside it no longer says that the missing points come from values against your convention.
- The answer in the score card is easier to see: the sentence at the size of the card's text and a larger button.
- API: `acceptValues` and `removeAcceptedValues` report the score of a period before and after (`period`, `date`, `segment`); the dry run of `useIdPattern` reports `id_names`, the campaign names the pattern makes clean.

## 5.14.0

- On a website whose campaign names are IDs, the score card says so first ("Your 3 campaign names are IDs") and shows on its button the score the click reaches; the dashboard widget offers the same button and opens the confirmation right there. On a dashboard whose findings widget asks already, the widget's line stays away.
- On a website that also uses readable campaign names, where the pattern for IDs would lower the score, the line above the findings offers to mark all campaign names of digits only (IDs) as correct in one go instead (one confirmation listing them; new IDs show up as findings again). Names such as 2026-11 or 24/7 keep their own buttons.
- The pattern of a website can be removed in one click from the line above the findings, with the score before and after; the pattern for all websites then applies, if there is one.
- API: `removeNamePattern` removes a website's own pattern for campaign names, with a dry run that reports the score before and after.

## 5.13.0

- Where a pattern for campaign names is in force, admins see it above the findings, with the way to change or remove it (for the pattern of all websites: to set one for this website); right after the one click for campaign IDs, too.
- Where campaign names of digits only cause most of the missing points and the click would not lower the score, the question about campaign IDs sits in the score card and the dashboard widget leads admins to it with one line; elsewhere it stays above the findings.
- Where the score would fall, the confirmation names this website's campaign names, clean today, that would then count as outside the pattern, with their share of the campaign visits. Its buttons say what they do ("Count IDs as intended", "Cancel"), as do those of "Mark as correct" and "Add to usual mediums"; on phones both buttons stay in view.
- The findings table as a dashboard widget shows the same compact layout as on phones where the widget is narrow, so the points are no longer cut off.
- API: the dry run of `useIdPattern` also reports `outside_pattern`, the campaign names that would turn into findings, with their visits and the checked campaign visits of the period.

## 5.12.0

- Teams that name every campaign by ID set the pattern for it in one click: where campaign names of digits only are findings, admins see the question once above the findings instead of a link in every row, and the confirmation shows the Campaign Score of the period before and after; where it would fall (names with letters then count as outside the pattern), it says so first. A pattern of your own is never replaced; then the line names it and leads to the website settings.
- API: `useIdPattern` sets the pattern `^[0-9]+$` for a website; with `dryRun=1` and a period it reports the score before and after.

## 5.11.0

- The dashboard widget says what to do where a finding has no suggestion ("Use a readable campaign name", "Use a medium from the list, or add yours", "Rename it to fit the pattern"); the table says the same to users who cannot change the settings.
- The help of the pattern for campaign names gives the pattern for names that are campaign IDs (^[0-9]+$).
- Campaign Score of all websites: websites without campaign visits in the period are folded into one line at the end of the table that opens them, so the websites that need work come first (where none has campaign visits, the table says so first); "Compare with the previous period" sits above the table.
- "Found in" under a finding of one value names only the other fields ("facebook / cpc" under a campaign name, "winter-sale (cpc)" under a source), not the row's own value again; findings with several spellings keep all three, to tell them apart.
- On wide screens the suggestion stands closer to its value.
- For a campaign name without letters, admins also get a link to the website settings: a team that names campaigns by ID sets a pattern there instead of marking every value as correct.

## 5.10.0

- The points of the findings make up what the score misses (apart from rounding and visits whose values Matomo's reports do not name): visits without source and medium now count, several spellings of a value without a clean spelling no longer lose points, and many small findings no longer have 0 points. The points can be higher than before; how the score is calculated does not change.
- A suggestion is always a clean value. For spellings of a number, of an unusual medium or outside the pattern for campaign names, Campaign Score suggested a value that was itself a finding; such spellings are now one finding that names the problem. The suggestions agree with each other and with clean spellings that are in use already ("Brand | DE" beside "brand_de" becomes "brand_de"), and never mix hyphen and underscore. For keywords and contents, which hold free text, the suggestion is a spelling that is in use.
- Suggestions keep accented letters ("Soldes d'été" becomes "soldes-d-ete", not "soldes-d-t"); for other scripts, such as Cyrillic, there is no suggestion instead of a rest of the value, and such a medium is compared as it is. Usual mediums with accents that were added by button before were stored without those letters; please add them once more.
- "New" and "fixed since the previous period" follow the value, not its spelling: a finding is fixed only when none of its values has visits any more. A previous period of which nothing could be checked is no comparison.
- Possible typos are only shown when the more visited value leads to a clean one, so a campaign ID is never suggested.
- The weekly email names the right number of new findings when the score falls; with more than 23 findings it named too few. Without a previous period it no longer has an empty row with a 0, and a missing value is named ("(not set): Campaign medium") instead of an empty row.
- Values with "&" or quotes that you type into "Campaign values marked as correct" take effect (until now only the button "Mark as correct" did), and a medium typed in another spelling ("FB Ads") counts as usual.
- The website settings of Campaign Score (Administration, Websites, Manage) say which plugin they belong to and explain in plain words which campaign values they mean, what they do and when you need them; the settings about source and medium say when they need Marketing Campaigns Reporting. Labels are clearer ("Campaign values marked as correct", "Additional usual campaign mediums", "Own list of usual campaign mediums").
- "Number only" is described as it works: campaign names without letters, "24/7" and "50%" included.
- Where the pattern for campaign names (of the website or of all websites) allows only IDs, no names such as summer-sale, it decides about campaign names without letters: one that matches it is intended, one that does not is outside the pattern. A team that names campaigns by ID sets a pattern such as `^[0-9]+$` instead of switching the check off for all websites.
- For a campaign name without letters the findings table first says what to do ("Use a readable campaign name"), then offers "Mark as correct".
- The guide beside the score card no longer says that the missing points come from values typed by hand: they come from values that do not follow your convention, campaign IDs included.
- The visitor log of a finding (row action "Visits log") also finds the visits of values with "&", apostrophes or quotes; until now it showed none.
- The guide beside the score card and the table of all websites name the same numbers as the score card: the missing points and the change since the previous period.
- On phones the button that loads the scores of all websites shows its whole label; the mark "new" is easy to read in light and dark mode; the labels above the findings keep their distance from the edge on the dashboard; Campaign Score over time shows a single score as a point.
- API: `score_gain` has up to four decimals (one before); `getScore` has `new_findings`; the documentation of the list methods says how to get more than 100 rows (`filter_limit=-1`).

## 5.9.0

- Campaign names made only of digits, such as "12345" or an ad platform's campaign ID, are a finding ("Number only") and lower the score. Switch it off in the settings for all websites if your team names campaigns by ID on purpose.
- API: the finding type `numeric` (also as `findingType`), and `getRules` reports `numeric_names`.

## 5.8.0

- Every finding shows how many score points it costs, and the findings are sorted by them: fix the top ones first.
- The score card names the result in words (good, needs work, poor), shows where the missing points are (campaign name, source and medium, in points with their findings), and counts the findings fixed since the previous period.
- Filter the findings by type with one click above the table.
- Spelling variants show as small labels with their visits, the clean spelling marked.
- Rows without a suggestion say what to do instead of showing "-".
- "Mark as correct" replaces "Accept value", and an unusual medium that is right for your website goes into its usual mediums with one click ("Add to usual mediums", new website setting "Additional usual mediums").
- One click in the score card sends you the Campaign Score every week by email. When the score falls by 5 points or more, the email opens with that news and marks the new findings.
- The overview of all websites can compare each website with the previous period.
- The setting "Usual mediums" lists the whole default list below the field.
- The small score trend shows each period as a dot; the dashboard widget lists the findings worth the most points, with their points and what fixing them brings.
- On phones the findings table shows the value with its fix below it and the points, without sideways scrolling.
- API: `getFindings` has `score_gain` and the filter `findingType`; `getScore` has `previous_score`, `score_name`, `score_source`, `score_medium` and `fixed_findings`; new `addUsualMediums`, `removeUsualMediums` and `addEmailReport`; `getScoresForAllSites` takes `withPreviousPeriod=1`.
- On narrow screens the tip under a report shows a shorter link, so it no longer makes the page wider than the screen.
- The tip about campaigns now offers the free plugin Feinwerk Campaign Manager; where it is installed, the tip leads to its campaign overview, and once it is connected, the tip no longer shows.
- The label of the "Install and activate" button of the Feinwerk Connector page sits centred.

## 5.7.0

- Right under Matomo's Campaign Names report a line shows the Campaign Score of the period with its number of findings and a link to them (no link when there are none).
- Admins accept a value with a visible "Accept value" button in rows without a suggestion; the hover action stays.
- The 30-day pause of the place beside the score card now comes from the shared notes of all Feinwerk plugins; a place closed with 5.6.0 stays empty for the rest of its 30 days.
- API error messages show the value given without quotes, so they read plainly in every output format.
- API: `getRules` shows the rules a website is checked by and whether each comes from the website, the settings for all websites or the default; `removeAcceptedValues` takes accepted values back; `acceptValues` and `removeAcceptedValues` offer `dryRun=1` and report which values changed. A wrong `idSite` or `dryRun` answers with a message that names the parameter.
- The links of the score card and of the overview of all websites keep the selected segment.
- The correction list is also a report in Matomo's report list ("Campaign value corrections"), so it can be sent as a scheduled email report and found by API clients.
- The report help explains that a value shown as "(not set)" is missing in the campaign link, and that there is no score without campaign visits that can be checked.
- The small score trend in the score card keeps every period in its place; periods without a score show as a faint dotted line.
- Without campaign visits in a period, the score card links to the last period with campaign visits, or else to the whole month or year, so one click leads to a score.
- The accept dialog shows the value in quotes, and the keyboard focus returns to the row when it closes.
- On phones the picture of the guide to Feinwerk Campaigns sits above its text.
- The score card and the guide keep the same space to the next report as Matomo's own reports, and the overview of all websites lines up with its title.
- Widgets embedded in other pages no longer show the link "Show all findings".
- The help of the setting "Usual mediums" matches the pre-filled list: empty the field and save to go back to the default list.
- The notes and the connector installer work together with the newest copies in other Feinwerk plugins.

## 5.6.0

- The findings table stays readable on tablets and phones: values and where they occur wrap at word boundaries, and every column starts at the top.
- "Campaign Score of all websites" no longer makes the page scroll sideways on phones; its headers wrap and the table scrolls within its box.
- Dashboard widget: each of the largest problems shows the value and its visits on the first line and the problem below, also in a narrow dashboard column.
- Without campaign visits in the period the findings say so instead of "No problems found" (and where campaign visits could not be checked, they say that and why), the score card names the next step, and the guide to Feinwerk Campaigns shows no steps for a file that cannot be exported.
- Accepting a value uses Matomo's own dialog, which follows dark mode, and an error is shown with its reason in every language.
- Better contrast for the amber score and the first step of the guide.
- The findings table shows the fix right beside the value: Value, Suggestion and Visits, with the problem and the field as a small line under the value; exports and the API keep every column. French puts its space before the colon.
- Dashboard widget: each of the largest problems also shows its suggestion.
- Accepting a value asks a short question with the explanation below it.
- Beside the score card, "×" now empties the place for 30 days; only then the next note follows there.
- API: every method describes its parameters with their allowed values, and wrong input gets a message that names the parameter, the value given and what is allowed (HTTP 400); the README has an example call for each method.
- "Install Feinwerk Connector": the button shows "Installing the connector…" and takes no second click, the page speaks the language of Matomo, connector files that do not fit this Matomo are installed again instead of activated, and "Feinwerk Plugins" in the administration menu has its icon.
- The tip on Matomo's administration home now sits below Matomo's own notices, and the small Feinwerk Campaigns card in the dashboard widget wraps in a narrow column; every "×" of the notes is easier to hit and keeps the keyboard focus on the page.

## 5.5.1

- "Install Feinwerk Connector" under Administration › Feinwerk Plugins: where plugin administration is switched off in Matomo and the connector's files are already there, the page now shows the command that activates it.

## 5.5.0

- New: super users who do not have the free Feinwerk Marketplace Connector active find "Install Feinwerk Connector" under Administration › Feinwerk Plugins. One click installs and activates it from Matomo's Marketplace, after Matomo's usual password check. Where Matomo cannot install plugins itself, the page explains the manual way; inside Matomo for WordPress it leads to the Marketplace in WordPress. `connector_installer = 0` in the section `[FeinwerkMarketplaceConnector]` of config.ini.php removes the entry for all Feinwerk plugins; in `[FeinwerkCampaignScore]` it removes only Campaign Score's own.
- Matomo for WordPress: the info box on Marketing Campaigns Reporting now leads super users to the Marketplace in WordPress instead of Matomo pages that are switched off there, and no paid Feinwerk plugins are recommended there.
- Notes on Feinwerk offers no longer get in each other's way when several Feinwerk plugins show them on the same page.
- Campaign Score is now also available in French, Spanish and Italian.

## 5.4.0

- Demo mode for test instances: `promotions_demo = 1` in the section `[FeinwerkMarketplaceConnector]` shows every note and every paid plugin, also the installed ones, and "×" hides them for the browser session only. Every off switch still wins.
- After the guide beside the score card is hidden, admins now also see the paid Feinwerk plugins they do not have yet, with a link to the plugin's page on plugins.feinwerk.io and a line that their super user can install it; super users keep the link to the Feinwerk Plugins screen. With the Feinwerk Marketplace Connector 5.5.0 or newer the list comes from the store; without the connector the plugin shows them from a list it ships itself.
- The notes on Feinwerk offers (the guide beside the score card, the banner on the administration start page and the boxes on Matomo's reports) show the Feinwerk Plugins logo.

## 5.3.1

- Wrong input to the plugin's API now answers with HTTP 400 on Matomo 5.0 as well (it answered 200 there with the error message).
- Campaign Score over time shows no point for a period without campaign visits instead of 0 %; the line runs from one period with campaign visits to the next.

## 5.3.0

- For admins, a short guide to Feinwerk Campaigns now stands beside the score card: why the score misses points, then export the naming convention, upload it to Feinwerk Campaigns and build clean links. The score card is larger and centred, with the correction list under its text. "×" hides the guide for 30 days; super users then see the paid Feinwerk plugins they do not have yet in the same place, one at a time (with a recent Feinwerk Marketplace Connector).
- Under the findings, a link with the mark of Feinwerk Campaigns replaces the tip line.
- Without campaign visits in the period the score card offers no downloads.
- The scripts and styles of the notes are the same as in the other Feinwerk plugins, so they no longer interfere with each other on one page.

## 5.2.0

- Without the free plugin Marketing Campaigns Reporting, an info box above the report explains how to get the checks of source, medium, content, group and placement (on the dashboard widget the short note stays).
- Wrong input to the plugin's API (for example a date range for the overview of all websites) now answers with HTTP 400 instead of a server error.
- The note on Matomo's Administration home page now sits at the top of the page instead of at its end.
- For admins, the dashboard widget shows a small card on Feinwerk Campaigns below its link; its × hides only the card for 30 days, and `promotions = 0` switches it off like the other notes.

## 5.1.1

- Fixed: on Matomo instances with many large websites, Campaign Score of all websites could fail to load; it now loads there too.
- Campaign Score of all websites on large instances: with more than ten websites it loads on a click, it shows the 100 websites with the most visits (before: the first 100 by ID), reads them ten at a time and keeps the result for 15 minutes; for a date range it asks for a day, week, month or year.
- Campaign Score of all websites reads Matomo's campaign report without its keywords where Marketing Campaigns Reporting has the values, and a very large website on its own.
- The score over time and the small line on the score card read a few periods at a time and only the reports the score needs, with far less memory on large websites (API: for several periods the score has no findings count).
- Next to "Export as naming convention for Feinwerk Campaigns" admins find a link to the page of Feinwerk Campaigns that takes the file.
- The tip below the report keeps its hide control right after its link and no longer wraps next to older Feinwerk plugins.

## 5.1.0

- New: below each finding you see where the value occurs (campaign name, source and medium), and a click opens Matomo's visitor log with exactly these visits.
- New: findings that were not there in the previous period are marked "new".
- New: the score card shows the change to the previous period and a small line with the last eight periods; the report "Campaign Score over time" shows the score as a graph and can be used in scheduled email reports and alerts.
- New: admins can accept a value directly in the findings table; it then counts as clean for the website.
- New: settings per website (accepted values, usual mediums, separator, pattern for campaign names) on top of the settings for all websites.
- New checks: source aliases such as "fb" for facebook, the separator rule (hyphen or underscore, and values that mix both), an optional pattern for campaign names, hints on possible typos (they do not lower the score), and with Marketing Campaigns Reporting also campaign content, group and placement.
- New: "Campaign Score of all websites", a table with the score of every website for users with access to more than one website.
- New: download the correction list as CSV, and export the clean values as a starting naming convention for Feinwerk Campaigns.
- The feedback question and the tip below the report take one low line each and never wrap.

## 5.0.0

- Versions: Matomo 5: version 5.x of this plugin, Matomo 6: version 6.x.
- First version: Acquisition > Campaign Score shows how clean your campaign values are, as one score with its basis ("650 of 800 campaign visits with clean values").
- Findings with a suggestion for each value: spelling variants, values with capital letters, spaces or other characters, unusual mediums and missing campaign names, sources or mediums.
- Checks campaign name and keyword with Matomo's campaign report, and also source and medium with the free plugin Marketing Campaigns Reporting.
- List of usual mediums in the general settings, by default the mediums that Feinwerk Channel Grouping assigns to a channel.
- Dashboard widget with the score and the three largest problems.
- Works in light and dark mode, German and English.
