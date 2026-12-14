# Installation

## Requirements

- PHP 8.4+
- CodeIgniter 4.7+
- Bonfire 2, installed and set up (Koru tracks Bonfire's `develop` branch until its first release)

## Install

Koru isn't on Packagist yet. Until it is, add the repository to your app's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/lonnieezell/koru" }
]
```

Then require it, run the migrations, and give your groups Koru's default permissions:

```bash
composer require lonnieezell/koru:dev-main
php spark migrate --all
php spark bonfire:permissions
```

CodeIgniter discovers Koru through Composer, so there is nothing to register by hand. Koru adds itself to Bonfire as
a package module from its own `Config\Registrar`.

## Check it works

- Visit `/forum`: the empty forum home renders inside your site's theme.
- Sign in to the admin as a superadmin or admin: **Forum** appears in the sidebar.

## Permissions

`bonfire:permissions` grants these to Bonfire's default groups:

| Permission | Lets a user | superadmin | admin |
|---|---|:-:|:-:|
| `koru.moderate` | Moderate forum topics and posts | ✓ | ✓ |
| `koru.manage` | Manage forums, tags and forum settings | ✓ | ✓ |
| `koru.bypass-throttle` | Never be rate-limited by the forum | ✓ | |

Bonfire has no moderator group. To have forum moderators who aren't admins, create a group in **Settings → Groups**
and give it `koru.moderate`.
