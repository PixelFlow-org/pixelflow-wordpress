## Context

See `proposal.md`. The brief lives outside the repository (a `readme.txt`, `screenshot-1.png` to
`screenshot-11.png`, `banner-772x250.png`, `banner-1544x500.png`); the operator hands its path
to the engineer in the dispatch. Its `readme.txt` was written against 1.2.3: `Stable tag:
1.2.3` and no 1.3.0 changelog entry. Listing images live in `.wordpress-org/` (ten
screenshots, two banners, `icon.svg`), kept out of the zip by `build_plugin.sh` and mirrored to
SVN `assets/` by `publish_plugin.sh` (main spec `wordpress-org-listing`). `pixelflow.php`
lines 3-4 carry `Plugin Name` and `Description`.

## Goals / Non-Goals

**Goals:** the modified `wordpress-org-listing` requirements: eleven captioned screenshots,
the new display name in both places, installation steps that match 1.3.0.

**Non-Goals:** see proposal.

## Stack

| Scope | Stack token | Where |
|---|---|---|
| backend | wp-plugin | `readme.txt`, `README.md`, `pixelflow.php` header, `.wordpress-org/` |

## Decisions

Starting position for the implementing agent:

- **Take the brief's readme whole, then re-apply the two deviations**: `Stable tag: 1.3.0` and
  the whole current `== Changelog ==` section (1.3.0 entry included, with whatever wording the
  sibling change `remove-pf-loc-location` gives it), and Installation step 4 as in the
  proposal. Rejected: patching the current readme section by section, which risks missing
  brief edits.
- **`pixelflow.php` `Description` takes the brief's short description**, as the archived
  `update-wporg-listing` did with the previous one; comment header only.
- **Images are copied byte for byte**; `screenshot-11.png` is new, nothing is deleted;
  `icon.svg` stays.
- **`README.md`**: update the parts that mirror the readme (name, short description, feature
  list) without restructuring the file; its changelog stays.
- **Checks, run by the engineer and quoted in the report**: screenshot files 1..11 against
  eleven captions; readme title equals `Plugin Name`; every external URL in `readme.txt`
  answers 2xx after redirects; no Installation step names "Save Changes & Insert Script".

## Risks / Trade-offs

- [The brief's screenshots may show UI from before 1.3.0.] → Accepted; the listing images are
  marketing material supplied by the brief.
- [Both this change and `remove-pf-loc-location` touch the 1.3.0 changelog line.] → This
  change keeps the line as it stands when it is implemented; run it after
  `remove-pf-loc-location` task 1.4.

## Migration Plan

Ships in 1.3.0. The SVN `assets/` mirror happens at publish time.

## Open Questions

