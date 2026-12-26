# Admin views use the nonexistent class bg-surface-read — request

*Bug filed by Takt while working on `collaborative-stories-activities`.*

## Seen

About 30 admin views (Calendar _form and index, Quote Contest config, News, FAQ, StaticPage, Auth, StoryRef, Moderation, Events, Config feature-toggles, Profile user-search-results, Administration reorderable-table) use `bg-surface-read`. Neither tailwind.config.js nor app.css defines it; only the component class `.surface-read` exists. Form controls with `bg-surface-read text-on-surface` therefore fall back to white and show pale text in the dark theme. This unit copied the pattern and failed its visual check on dark theme until the fix step switched its three controls to `surface-read`.

## Where

app/Domains/*/Private/Resources/views/** (grep `bg-surface-read`)

## Expected

Replace `bg-surface-read` with `surface-read` (or the right existing utility) everywhere, so the controls read correctly in dark mode and new units stop copying a broken pattern.
