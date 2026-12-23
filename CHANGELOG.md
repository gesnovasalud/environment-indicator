# Changelog

All notable changes to `environment-indicator` will be documented in this file.

## v1.4.0 - 2026-12-23

- The change history now hides the lines under the release notes headings listed in `environment-indicator.github.hidden_sections` (default `Tareas internas`). If you published the config file, add `'hidden_sections' => ['Tareas internas']` under `github`; without it nothing is hidden.

### Tareas internas

- Bump the `zizmor-action`, `changelog-updater-action` and `git-auto-commit-action` GitHub Actions.

## v1.3.0 - 2026-12-16

**Breaking:** rename the release history variables. Only `GITHUB_RELEASES_REPOSITORY`, `GITHUB_RELEASES_APP_ID`, `GITHUB_RELEASES_INSTALLATION_ID` and `GITHUB_RELEASES_PRIVATE_KEY_BASE64` are read; `GITHUB_*` and `services.github.*` are ignored.

## v1.0.0 - 2026-11-18

Initial release: Filament plugin that shows a colored bar and a badge with the current environment, version (APP_VERSION) and, in local, the git branch.

## 1.0.0 - 2026-11-18

- initial release
