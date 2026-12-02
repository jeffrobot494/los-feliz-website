# Events preview: cases to try

Open the [disposable preview](http://127.0.0.1:33838/events/). These are synthetic
posts with varied existing theme photographs. Their Instagram links are placeholders.
The real Local site and hosted site do not contain these records.

The preview keeps **83 past events, 3 upcoming events, and five archive pages**.
The first archive page contains most special examples; the rest provide pagination
coverage. Each caption identifies itself as a development fixture.

| Look for / search | Expected behavior |
| --- | --- |
| Upcoming: **Ongoing range** | Started yesterday, ends tomorrow; remains upcoming and agrees with Home’s next event |
| Upcoming: **Upcoming evening** | ISO date with 6–8 pm times; follows the ongoing event |
| Upcoming: **Undated upcoming** | The newest qualifying post has no date; it appears after the dated upcoming events |
| [All-day event](http://127.0.0.1:33838/events/?events_q=allday#past) | Shows a date without invented clock times; classification uses the end of that day |
| [Date range](http://127.0.0.1:33838/events/?events_q=daterange#past) | Several-day event uses its final date/time for archive order |
| [Cross-month](http://127.0.0.1:33838/events/?events_q=crossmonth#past), [cross-year](http://127.0.0.1:33838/events/?events_q=crossyear#past) | Both ends of a month/year boundary display correctly |
| [Same end time](http://127.0.0.1:33838/events/?events_q=tiedate#past) | ISO and US date formats produce equal end times; the two records keep a stable order on refresh |
| [One start time](http://127.0.0.1:33838/events/?events_q=singletime#past) | Shows the supplied start time; no invented closing time appears |
| [Older undated](http://127.0.0.1:33838/events/?events_q=undated#past) | Older undated and invalid-date examples use publication dates in Past events; the newest undated example stays above in Upcoming |
| [Invalid date](http://127.0.0.1:33838/events/?events_q=invaliddate#past) | February 31 is treated as undated, rather than rolled into March |
| [Long title/caption](http://127.0.0.1:33838/events/?events_q=longcaption#past) | Title/excerpt truncate; the entire caption is still searchable |
| [blue lantern](http://127.0.0.1:33838/events/?events_q=blue%20lantern#past) or [Juniper](http://127.0.0.1:33838/events/?events_q=Juniper#past) | Finds one record using words beyond its visible excerpt |
| [marigold](http://127.0.0.1:33838/events/?events_q=marigold#past) | Finds text after an Instagram-style separator, even though that text is omitted from the card excerpt |
| [Moonbeam](http://127.0.0.1:33838/events/?events_q=Moonbeam#past) | Finds a title-only keyword |
| [100%](http://127.0.0.1:33838/events/?events_q=100%25#past), [under_score](http://127.0.0.1:33838/events/?events_q=under_score#past), [[brackets]](http://127.0.0.1:33838/events/?events_q=%5Bbrackets%5D#past) | Punctuation is literal; `%` and `_` do not act as wildcards |
| [Mixed-case tags](http://127.0.0.1:33838/events/?events_q=mixedcase#past) | `ADOPTION`, `adoption`, and `#adoption` behave alike; `CAFÉ` matches `café`, while accents remain significant |
| [Multiple terms](http://127.0.0.1:33838/events/?events_q=adoption%20petco#past) | Every term must appear in the caption; Upcoming stays unchanged |
| [Image fallback](http://127.0.0.1:33838/events/?events_q=fallbackimage#past) | A record with no saved image uses the site’s fallback photograph; text and link remain usable |
| [Short caption](http://127.0.0.1:33838/events/?events_q=shortcaption#past), [Unicode](http://127.0.0.1:33838/events/?events_q=unicode#past) | Check compact content, emoji, accents and punctuation at mobile width |
| [Same title, two posts](http://127.0.0.1:33838/events/?events_q=samecaption#past) | Two different Instagram media IDs remain two records despite matching titles |
| [Large ID](http://127.0.0.1:33838/events/?events_q=largeid#past) | A media ID longer than a normal integer remains intact |
| [Removed event tag](http://127.0.0.1:33838/events/?events_q=removedtag#past) | Zero results: this record was imported, then lost its event tag; its stored data remains but it is ineligible |
| [Page 5](http://127.0.0.1:33838/events/?events_page=5#past) | Exactly three final records; Previous/numbered links work and Next is disabled |

Also try changing a search while on page 2, then Back/Forward, refresh, Clear and
Escape. Search changes reset to page 1. A made-up search gives an empty state.

API failure, lock recovery, download retry, overlapping requests and exact clock
transitions are exercised in automated tests; a static caption alone cannot
demonstrate those conditions. The integration tests retain a separate deterministic
baseline, while the normal CLI fixture loader installs this human-review dataset.

Reload only this disposable dataset with
`python tools/events/dev-environment.py fixtures load`; remove its namespaced
records with `python tools/events/dev-environment.py fixtures cleanup`.
