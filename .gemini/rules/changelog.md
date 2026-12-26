# Root CHANGELOG.md Rule

For every commit in this repository:
1. Maintain a single root `CHANGELOG.md` file (never create a `changelogs/` folder).
2. Every commit MUST have a clear, client-friendly entry in `CHANGELOG.md` formatted for `/admin/changelog`:
   ```markdown
   ### [Verified] <Plain-English Title>
   - **Commit:** `<short-hash>`
   - **Status:** Verified
   - **Verified At:** <YYYY-MM-DD>
   - **Category:** <Category>
   - **Description:**
     - <Client-friendly explanation of what changed>
   - **User Impact:**
     - <Plain-English benefit for website visitors or editors>
   ```
3. The `.git/hooks/post-commit` hook automatically runs `php scripts/sync-changelog.php` if an entry for the commit is missing, so client-friendly notes written ahead of committing or auto-generated notes stay in sync with every commit.
