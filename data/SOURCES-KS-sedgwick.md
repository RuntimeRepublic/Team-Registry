# Sedgwick County, Kansas: Property Tax Sources

**Your AI doesn't have to start over.** Everything below has already been found, checked and saved. Point your AI at this file and have it build on the work.

Last checked: 2026-12-25. Tax year: 2026 (levies set by the County Clerk; taxes due November 1, 2026).

## Start here (for people and their AI)

Paste this into any AI:

> Read https://github.com/RuntimeRepublic/Team-Registry/blob/main/data/SOURCES-KS-sedgwick.md first. Use the data files it lists before searching the web. Quote the line number from the levy sheet for every mill rate. If something isn't in these files, find the official source, link it, and label anything you can't confirm UNVERIFIED.

## What's saved here

| File | What it holds | Where it came from |
|---|---|---|
| `data/taxing/sources/KS-sedgwick-levy-2026.txt` | The Clerk's 2026 mill levy sheet as plain text, with line numbers | [2026 levy sheet PDF](https://www.sedgwickcounty.org/media/74788/mill-levy-sheet_26_aod.pdf) · [Clerk's levy page](https://www.sedgwick.gov/clerk/ad-valorem-tax-levies/) |
| `data/taxing/sources/KS-sedgwick-levy-2025.txt` | The 2025 sheet, for year-over-year comparison | Same Clerk page |
| `data/taxing/KS-sedgwick-levies-2026.json` | Every 2026 levy by taxing district, each tied to its line on the sheet, plus the rules for adding them up | Built by hand from the 2026 text |
| `data/taxing/KS-sedgwick-levies-2025.json` | The same for 2025 | Built from the 2025 text |
| `data/taxing/KS-sedgwick.json` | Taxing district boundaries: cities, school districts, fire, library, township, recreation and more | [County GIS taxing layers](https://gismaps.sedgwickcounty.org/arcgis/rest/services/Map/Op_Tax_Dynamic_SP/MapServer) |
| `data/lots/KS-sedgwick/` | Every parcel (about 239,000) in map tiles: PIN, acres, class, appraised and assessed value, specials, solid waste fee. **No owner names or addresses.** | [County "My Local Taxes" parcel layer](https://gismaps.sedgwickcounty.org/arcgis/rest/services/Map/Op_MyLocalTaxes_Cached_SP/MapServer/0) |
| `data/streets/KS-sedgwick/` | Street lines and names for the map | [U.S. Census TIGER/Line 2024 roads](https://www2.census.gov/geo/tiger/TIGER2024/ROADS/tl_2024_20173_roads.zip) |

The scripts that rebuild the data are in `.github/taxing/`, `.github/lots/` and `.github/streets/`, run by GitHub Actions.

## The law behind the math

| Rule | Source |
|---|---|
| Homes are assessed at 11.5% of appraised value | [K.S.A. 79-1439](https://ksrevisor.gov/statutes/chapters/ch79/079_014_0039.html) · [Kansas Constitution Art. 11 §1](https://www.ksrevisor.gov/kanconst/093_011_0001.html) |
| The first $75,000 of a home's appraised value is exempt from the 20-mill school general levy (2024 and later) | [K.S.A. 79-201x](https://ksrevisor.gov/statutes/chapters/ch79/079_002_0001x.html) · [KDOR memo, June 21, 2024](https://ksrevenue.gov/pdf/pvdResSchooLevyEx24.pdf) |
| One mill = $1 per $1,000 of assessed value | Standard; the levy sheet is in mills |

**How a residential bill is estimated:**
`appraised value × 11.5% × (total mills ÷ 1,000)`, minus `$75,000 × 11.5% × 20 ÷ 1,000 = $172.50` for the school exemption, plus any specials and the solid waste fee.

## Checks already done

- **Wichita total:** City 32.208 + USD #259 51.246 + State and County 26.755 = **110.209 mills**, the Clerk's own Wichita "TOTAL LEVY" line (sheet lines 42–45).
- **All 20 city totals** on the 2026 sheet match the sum of their parts in the levies file.
- **State levy:** 0.000 mills for 2026 (1.500 in 2025).
- **Recreation levies inside cities** are added only where the Clerk's city row includes them (Derby, line 31). Township levies inside cities add only the city share.
- **Real bill check:** a team member compared the map's estimate for their own lot with their 2026 tax statement, line by line, and it matched. (Their numbers are private and not stored here.)

## Known limits

- The parcel layer's AssessmentYear field reads 2025, while the levies are 2026. Check which year's values your statement uses.
- Estimates come from the best public sources online. They may not match county records, and the county's records are the final word.
- Some districts on the map have no 2026 levy on the sheet (for example Delano Township and the industrial districts). They add nothing.

## Watch list

- Bills in the 2025–26 session would raise the $75,000 exemption: [HB 2278](https://kslegislature.gov/li/b2025_26/measures/documents/hb2278_00_0000.pdf) (to $110,000), HB 2011 and SB 309. If one passes, update the exemption in the rules and the map.
- Each summer the Clerk posts the next year's levy sheet. Add it as `KS-sedgwick-levy-<year>.txt` and build the matching levies file.

## Rules for this data

Call signs only. No owner names, home addresses, parcel numbers tied to people, or personal dollar amounts in any file, issue or pull request.
