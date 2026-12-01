# Email to Theme

A Mautic 7 plugin that turns an email built with the drag-and-drop (MJML) builder into an
email theme, or updates an existing theme from it.

## Setup

1. Install: `php bin/console mautic:plugins:reload`.
2. Enable it: Settings › Plugins › **Email to Theme** › Enabled. The plugin does nothing until then.
3. Optional settings on the **Features** tab:

| Setting | Default | What it does |
|---|---|---|
| Largest image (MB) | 5 | Larger images are not copied and keep their address. |
| Download images from other sites | Yes | Copy images that are not on this Mautic (public addresses only). |
| Backup folder | `/var/www/html/mautic/var/email-to-theme-backups` | Absolute path where a theme is zipped before an update. Read-only unless `MAUTIC_EMAILTOTHEME_ALLOW_BACKUP_DIR_CHANGE` is set (below). |

4. Optional: set `MAUTIC_EMAILTOTHEME_ALLOW_BACKUP_DIR_CHANGE=true` in `.env.local` to allow changing the
   backup folder. Not defined means false, and so does any value other than `true`, `1`, `yes` or `on`.
   While it is false the field is read-only, a submitted value is ignored, and the default folder is used
   even if another one was saved earlier. Read on each request, so no cache clear is needed.

## Using it

1. Open an email (Channels › Emails › click the email). Only emails built with the MJML builder
   show the buttons below, and only for users who may create or edit themes.
2. Click **Save as new theme** and enter a name. The folder name is made from it
   ("Spring Sale" → `themes/spring-sale`).
   Or click **Update theme** and pick the theme. It keeps its name and folder.
3. Optionally upload a thumbnail (PNG, JPEG, GIF or WebP; converted to PNG, at most 600 px wide).
4. Click **Save theme**. New emails can now start from the theme.

Emails that already use a theme do not change when the theme is updated: Mautic copies a theme
into an email when the email is created.

## What gets written

```
themes/<key>/
  config.json           name, builder grapesjsbuilder, feature email, plus "emailToTheme" (source email, date)
  composer.json
  thumbnail.png         the upload, or a placeholder
  html/email.html.twig  the email's MJML
  html/base.html.twig   standard wrappers (only added on update if missing)
  html/message.html.twig
  assets/               the email's images
```

- **Content**: the MJML is kept exactly as built, including tokens like `{contactfield=firstname}`.
  Text that looks like Twig (`{{`, `{%`, `{#`) is escaped so it comes out unchanged.
- **Images**: images on this Mautic (only from the media and themes folders, wherever the web root
  is) are copied from disk. Other images are downloaded over http(s) from public addresses only.
  Size limit and downloads are plugin settings (see Setup). SVG is accepted only from this Mautic. The file type is
  read from the bytes. Images that cannot be copied keep their address and are listed after saving.
  In the template, copied images use `getAssetUrl('themes/'~template~'/assets/…')`, as Mautic's own
  themes do.
- **Updating**: the whole theme folder is first zipped to `<backup folder>/<key>-<date>.zip`. If the backup fails, nothing is changed. Other files in the theme
  (page templates, other assets) are kept. An image with the same name but different content is saved
  as `name-2.png` and so on, so pages that use the old file keep working.
- **Mautic's own themes** (brienz, blank…) cannot be updated: a Mautic update would overwrite them.

To restore a backup, unzip it into `themes/` (it contains the `<key>/` folder).

## Permissions

- View access to the email (`email:emails:viewown` / `viewother`).
- `core:themes:create` to create a theme, `core:themes:edit` to update one.

## Limits

- Emails without MJML (code mode, the legacy builder) cannot be converted.
- Fonts referenced by URL and images in `srcset` are left as they are.

## Development

| Folder | Contents |
|---|---|
| `Controller/ConvertController.php` | `newAction` and `updateAction`, one route and form each |
| `EventListener/ButtonSubscriber.php` | the two buttons on the email page |
| `Form/Type/` | `NewThemeType`, `UpdateThemeType` (both extend `AbstractThemeType`), `ConfigFeaturesType` (settings) |
| `Integration/` | `EmailToThemeIntegration` and `Support/ConfigSupport` (settings tab) |
| `Service/` | `SettingsService`, `MjmlSourceService`, `AssetCollectorService` (uses `AssetReferenceService`, `LocalImageService`, `RemoteImageService`), `TemplateBuilderService`, `ThemeWriterService` (uses `ThumbnailService`, `ThemeBackupService`), `ThemeCatalogService` |
| `DTO/`, `Exception/` | value objects and exceptions |

Tests (unit and functional; functional tests write a randomly named theme to the real `themes/`
folder and remove it afterwards). From the Mautic root, inside DDEV:

```
rm -rf var/cache/test
bin/phpunit --bootstrap vendor/autoload.php -c plugins/EmailToThemeBundle/phpunit.xml.dist
```
