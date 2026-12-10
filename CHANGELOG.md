# Changelog

## Unreleased

### 0.2.0 — Containers as independent assets

- New assets **Container engines** and **Containers** (Assets menu), with list, search, history and trashbin. Read-only: rows come from the inventory.
- New automatic action **ContainerSync** (hourly, external mode). It mirrors the Docker containers GLPI's native inventory stores as virtual machines (`glpi_itemvirtualmachines`, type `docker`): one engine per host computer, one container per engine and name. Containers no longer reported go to the trashbin and are restored when they come back. Guards: nothing is trashed when no Docker row exists at all, or when more than the task parameter (default 25 %) of the known containers would be trashed in one run.
- New import rule **Docker container: no Computer [container]**, installed first in the import rules: GLPI no longer creates a Computer for each Docker container (UUID = 12 or 64 hexadecimal characters). Removed on uninstall.
- New **Containers** tab on host computers and on engines.
- The right `plugin_container_access` now covers Read / Put in trashbin / Delete permanently on the new assets (Super-Admin, id 4, gets all three on install and upgrade).
- Removed the Tools > Container CMDB placeholder page and its configuration link; the Assets entries replace them.
- No inventory hook: on GLPI 11.0.6+ plugins are not loaded while the inventory request runs.

### 0.1.0 review fixes

- Menu class extended `CommonGLPI` (no table) and gated the Tools entry through its own `canView()` (superseded by 0.2.0).
- Added French translation (`locales/fr_FR.po` / `.mo`).
- Catalog state set to `beta`; descriptions aligned with the Container Engine / Container scope.
- README: clarified that the read right is granted to the default Super-Admin profile (id 4) on install.

### 0.1.0

- Initial GLPI 11 plugin scaffold with a protected Tools menu entry, profile access right, and install/uninstall hooks.
