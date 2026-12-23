# Yenimibo for Teme: notes for agents

The Teme side of Yenimibo's "Send to site". The Yenimibo side is `packages/adapters/src/teme.adapter.ts` in the `yenimibo` repo, described in its `docs/TEME-SEND.md`. Change the two together: the tool ids and fields in `teme-plugin.json` are the contract between them.

- **Tools, not a public route.** Teme refuses a content write with no person behind it. A tool runs as the key's person.
- **A preview must be the same each time for the same call.** Teme previews again before a run and refuses if the two differ.
- **No workarounds.** The founder's rule: a gap in Teme is filed and filled in Teme, and the plugin leaves a marked place until then. Waiting: languages (temecms/teme#1214), an update's categories and tags (#1305), review for an existing article (#1299), images by ID (#1301), the edit address (#1302), Teme SEO's Target keyword (#1303), private articles (#1306).
- **Version** lives in `teme-plugin.json` and `Yenimibo::VERSION`; a test keeps them equal.
- **Tests** run from a Teme development checkout on a `_test` database, **never from balafama**: `php artisan test <this folder>/tests`. They use Teme's own test helpers to make an API key, which the testing kit can't do.
