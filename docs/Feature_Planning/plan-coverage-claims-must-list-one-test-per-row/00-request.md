# Plan coverage claims must list one test per row — request

*Improvement filed by Takt while working on `statistics-profile`.*

## Seen

statistics-profile phase 2: the Acceptance said "Every row of §1.5 is covered by a named test above". The 13 named tests left five rows uncovered: comment emptied by moderation, author deactivation and reactivation, the public↔community switch, unpublishBySlug and makePrivate. BUILD wrote exactly the named tests, VERIFY failed the phase, and a fix round added five tests.

## Where

.agents/skills/plan-phases/SKILL.md, the Tests / Acceptance bullets (~l.87-93)

## Expected

Add a rule: an Acceptance that claims a table or list is covered ("every row of §X") comes with the mapping row → named test, or row → earlier phase's test, written in the phase. A row with no test shows at PLAN, not at VERIFY. This saves a verify failure and a build round on any feature with a lifecycle or state table.
