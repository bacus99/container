# Container — GLPI 11 Plugin

[![GLPI](https://img.shields.io/badge/GLPI-11.0.x-blue.svg)](https://glpi-project.org/)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.1-777BB4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-GPL--3.0--or--later-green.svg)](LICENSE)

Container turns the Docker containers GLPI-Agent already reports into **independent assets**, instead of extra Computers.

```text
Hypervisor (existing GLPI item)
 └─ VM / Computer (existing GLPI item, inventoried by GLPI-Agent)
     └─ Container engine (Docker)      Assets > Container engines
         ├─ postgresql24               Assets > Containers
         ├─ redis01
         └─ nginx01
```

## How it works

GLPI-Agent reports each Docker container as a *virtual machine* of type `docker` on its host. Out of the box GLPI then:

- lists it in the host's **Virtualization** tab, and
- if **Administration > Inventory > Create computer for virtual machines** is on, creates a **Computer** for it, with the *default computer type for virtual machines* set in the same screen (this is why containers can show up as "VMware" computers, even on Azure hosts).

The plugin changes that as follows:

1. **Import rule** — on install it adds the rule *Docker container: no Computer [container]* at the top of **Administration > Rules > Rules for import and link equipment**. It refuses a Computer whose UUID is a Docker container ID (12 or 64 hexadecimal characters). Real computer UUIDs (36 characters) never match. The virtual machine row on the host is still recorded.
2. **Automatic action `ContainerSync`** (hourly, **Setup > Automatic actions**) — reads the Docker rows GLPI stored and mirrors them into:
   - **Container engines**: one per host computer (`Docker - <host>`);
   - **Containers**: one per engine and container name, so a re-created container (new ID, same name) stays the same asset.
3. **Containers tab** on each host computer, and on each engine.

A container no longer reported by a full inventory of its host is moved to the **trashbin** (never purged) and restored automatically if it comes back. Safety: nothing is trashed when the inventory holds no Docker container at all, or when more than 25 % of the known containers would go to the trashbin in one run (from 5 containers up). If such a removal is expected, raise the parameter of the automatic action (100 = no limit) for one run.

The plugin never writes to GLPI-Agent data, the Computer, or its Virtualization tab: no inventory hook is used (on GLPI 11.0.6+ plugins are not loaded during the inventory request).

### Limits

- **Docker only.** GLPI-Agent has no Podman module (a `docker` shim on a Podman host reports as Docker). LXC is left to GLPI.
- **No image name.** The agent sends the image, but GLPI does not store it, so the plugin cannot show it.
- **Up to one hour delay** between an inventory and the Container assets (frequency of the automatic action).
- **Computers already created for containers** before installing the plugin are not removed; they simply stop being updated.

## Requirements

| Component | Version |
|---|---|
| GLPI | 11.0.0–11.0.x |
| PHP | ≥ 8.1 |
| MySQL/MariaDB | 8.0+ / 10.5+ |
| GLPI cron | external (system cron running `front/cron.php` / `bin/console glpi:cron`) |

## Installation / upgrade

1. Copy this plugin directory to `glpi/plugins/container/`.
2. In GLPI, open **Setup → Plugins**, install (or upgrade) and enable **Container**.
3. Check that the rule *Docker container: no Computer [container]* is **first** in **Administration > Rules > Rules for import and link equipment**.
4. Grant **Containers and container engines** (Read / Put in trashbin / Delete permanently) to the profiles that need it. GLPI's default **Super-Admin** profile (id 4) receives every right on install; log out and back in afterwards so the **Assets** entries appear.
5. Optional: run **ContainerSync** once from **Setup > Automatic actions** instead of waiting for the next hour.

Uninstalling drops every Container and Container engine asset and removes the import rule (GLPI then creates Computers for containers again if the inventory option is on).

## Building a release

```powershell
.\build.ps1
.\build.ps1 -Version 0.2.1
```

The release archive is written to `dist/`. The `LICENSE` file is a stub and must be replaced with the full GPL-3.0 text before catalog publication.

## License

[GPL-3.0-or-later](LICENSE)

## Author

Christian Bernard
