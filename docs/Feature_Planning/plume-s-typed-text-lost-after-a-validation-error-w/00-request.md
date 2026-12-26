# Plume's typed text lost after a validation error when the writing form is not shown — request

*Bug filed by Takt while working on `collaborative-stories-writing`.*

## Seen

In collaborative-story.blade.php, `_typed-text` is included only when the session holds `cs_writing_refusal` or `cs_writing_conflict`. A `SaveChapterTextRequest` validation failure (blank title, note over 1000) flashes only errors and old input. If the form is not open at that moment (the plume was unassigned, or writing closed in the meantime), the page shows neither the form nor the typed text, and what the plume typed is lost.

## Where

app/Domains/Calendar/Private/Activities/CollaborativeStory/Resources/views/components/collaborative-story.blade.php (the @if around _typed-text)

## Expected

Show `_typed-text` whenever there is old writing input (title, content or note) and the panel is not open, including after a plain validation error. Add a test where an unassigned plume posts an invalid form and the typed text is still in the page.
