# Roadmap

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, `Store`, `Token`, `Product`, `Gateway` and `MailGuard` (F3, F4), then `Runner`, `Loopback` and the five `Steps` with a manual "Run a test" on the screen (F1, F2, F6). Milestone 2: `Cleanup` and the no-side-effects suite (F3). Milestone 3: `Schedule`, `Alert` and the settings (F5, F7). Milestone 4: the status header, WP-CLI, Copy diagnostics, the hook that reports each run to other plugins, the multisite and uninstall suites (§11, §14).

**v0.2** (SPEC §7 "v0.2 scope", features F8 to F10). v0.2 issues do not wait for the v0.1 release. **Build order:** after Milestone 4: `Paths` and the `digital` shipping skip (F8); then `perfchk_addresses` and the address path (F9); then the path choice on the screen, in REST and in WP-CLI, with the Path column (F10).

**v0.3** (SPEC §7 "v0.3 scope", feature F11): the owner puts the default path and the extra paths on the daily or weekly schedule, with one stored option `perfchk_schedule_paths` and a per-path alert. Build issues come from the planner once this spec PR merges; they do not block v0.1.

**Next:** feedback from the first users, then the Decisions for Mike on the v0.2 PR (real product, real gateway, outside alerts; scheduling the extra paths is decided, v0.3), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
