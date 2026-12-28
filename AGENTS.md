# Yenimibo for Teme: notes for agents

The Teme side of Yenimibo's "Send to site". The Yenimibo side is `packages/adapters/src/teme.adapter.ts` in the `yenimibo` repo, described in its `docs/TEME-SEND.md`. The tool ids and fields in `teme-plugin.json` are the contract between them: change the two together, and only add to it, because sites update when they like.

- **Tools, not a public route.** Teme refuses a content write with no person behind it. A tool runs as the token's person.
- **A preview must be the same each time for the same call.** Teme previews again before a run and refuses if the two differ.
- **No workarounds.** A gap in Teme is filed and filled in Teme, and the plugin leaves a marked place until then.
- **Languages** come from Teme's own `GET /languages`, which the Yenimibo side reads. No tool is needed.
- **Version** lives in `teme-plugin.json` and `Yenimibo::VERSION`; a test keeps them equal.

## Tests

They run from a Teme site's own code, on a database of their own whose name ends in `_test`, never the site's:

1. Copy Teme's `phpunit.xml` here as `phpunit.local.xml` (git-ignored), with `DB_DATABASE` forced to `yenimibo_test` and the ports of your database and cache.
2. Check that Teme's `bootstrap/cache/config.php` doesn't exist.
3. From Teme's folder: `php vendor/bin/pest --configuration=<this folder>/phpunit.local.xml <this folder>/tests`.
