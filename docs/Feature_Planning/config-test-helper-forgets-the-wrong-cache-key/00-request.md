# Config test helper forgets the wrong cache key — request

*Bug filed by Takt while working on `collaborative-stories-activities`.*

## Seen

`setParameterValue()` in app/Domains/Config/Tests/helpers.php:86 calls `Cache::forget('config_parameters:all')`, but ConfigParameterService caches under `config_parameters:values` (service line 236, and Config AGENTS/README say so). A value set after the first read in a test stays stale. This unit's Calendar helper had to forget the right key itself.

## Where

app/Domains/Config/Tests/helpers.php:86

## Expected

The helper forgets `config_parameters:values`, so no domain's tests need their own workaround.
