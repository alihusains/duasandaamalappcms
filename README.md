# Duas and Aamal App Admin + DNA CMS

Laravel 13 admin panel and CMS.

- **Admin part**: Dashboard, Users, Notifications, App Settings.
- **DNA CMS** (for `dna_gu_final.sqlite`, combining `dnaweb` and `duas-review`): category tree, item editor (edit, add line above/below, reorder, bulk add), events, languages, Quran translations, history and database backup.

## Environment files

- `.env.dev` — development (local machine): `APP_ENV=local`, `APP_DEBUG=true`.
- `.env.production` — live PHP hosting: `APP_ENV=production`, `APP_DEBUG=false`.

Laravel always reads `.env`. Switch by copying the file you need:

```bash
cp .env.dev .env          # local development
cp .env.production .env   # live server
```

You can also run Artisan against a file without copying: `php artisan about --env=production`.

### Run locally with `run.sh`

```bash
./run.sh dev              # copy .env.dev to .env, start on port 8000
./run.sh production 8080  # copy .env.production to .env, start on port 8080
```

The script switches the environment, clears the config cache, and starts the server. Open the login page it prints.

## Local run

```bash
cp .env.dev .env              # development settings
php artisan key:generate
php artisan migrate --seed    # creates app DB + admin user + default settings
php artisan serve             # http://127.0.0.1:8000/admin/login
```

Default login: `shiaessentials@gmail.com` / `Duas&aamal@110`. Change it from **Users → Edit**.

The CMS data file is `database/dna_gu_final.sqlite` (set by `DNA_DB_DATABASE`). A copy of the original file stays at the project root as a backup.

## Screens

| URL | What it does |
| --- | --- |
| `/admin/login` | Admin sign in |
| `/admin/dashboard` | Counts for users, notifications, categories, items, events, languages, Quran |
| `/admin/users` | List, add, edit, activate/deactivate, delete users |
| `/admin/notifications` | Send notification (all active users or selected users), view receivers, delete |
| `/admin/settings` | App Settings: app versions, force update, maintenance, donation |
| `/admin/mcp` | MCP Access: create/revoke tokens, connection URL and agent config for AI agents |
| `/admin/cms/categories` | Category tree by language; drag to reorder, add/edit/delete, move up/down |
| `/admin/cms/categories/{id}` | Category meta + items: Edit, **Above**, **Below** (insert a line between two lines), move, hide/show, delete, drag reorder, bulk add |
| `/admin/cms/events` | Events list, add/edit/delete, filter by language/search |
| `/admin/cms/languages` | Language list, add/edit/delete (blocks delete while in use) |
| `/admin/cms/quran` | Surah list; open a surah to edit Arabic, translation and transliteration per language |
| `/admin/cms/history` | Audit log of CMS actions |
| `/admin/cms/export` | Download a consistent snapshot of `dna_gu_final.sqlite` |

## MCP access for AI agents

AI agents can connect to the admin with the Model Context Protocol (MCP).

1. Sign in to the admin and open **AI Agents → MCP Access** (`/admin/mcp`).
2. Create a token and copy it. It is shown only once.
3. Add this server to your MCP client:
   - URL: `https://your-domain.com/mcp` (local: `http://127.0.0.1:8010/mcp`)
   - Header: `Authorization: Bearer <your-token>`

Example config (`mcpServers`):

```json
{
  "mcpServers": {
    "duas-aamal-admin": {
      "type": "http",
      "url": "https://your-domain.com/mcp",
      "headers": { "Authorization": "Bearer YOUR_MCP_TOKEN" }
    }
  }
}
```

The MCP server uses the `laravel/mcp` package with `auth:sanctum` tokens. Only active users can connect. Tools:

| Tool | What it does |
| --- | --- |
| `dashboard_summary` | Dashboard counts and recent activity |
| `manage_users` | List, get, create, update, delete users, set active/inactive |
| `manage_notifications` | List, send (all/selected), delete, list receivers |
| `manage_settings` | Read and update app version, force update, maintenance and donation settings |
| `manage_categories` | List, get, create, update, delete, move, reorder categories |
| `manage_items` | List, get, create, insert above/below, update, delete, move, toggle visibility, reorder, bulk add |
| `manage_events` | List, create, update, delete events |
| `manage_languages` | List, create, update, delete languages |
| `manage_quran` | List surahs, get surah ayat + translation, update translation/Arabic |
| `cms_history` | Read CMS audit history |

Every MCP change is written to CMS History with the token owner's name. Revoke a token on the MCP Access page to stop an agent. After login never share a token in chat or commits.

## Hosting on PHP hosting

Requirements: PHP 8.3+ with `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `curl`.

1. Upload the project outside the public web root (for example `/home/USER/duasandaamal`). Set the domain **document root to `public/`**.
   - If you cannot change the document root: upload the project to `/home/USER/duasandaamal`, put the *contents* of `public/` into `public_html/`, then edit `public_html/index.php` so `require __DIR__.'/../vendor/autoload.php'` and `$app = require_once __DIR__.'/../bootstrap/app.php'` point to the real project folder (e.g. `__DIR__.'/../carvanehind/vendor/autoload.php'`).
2. Make these writable by PHP: `storage/`, `bootstrap/cache/`, `database/`, `database/database.sqlite`, `database/dna_gu_final.sqlite` (and the `database/` folder itself, because SQLite writes `-wal`/`-shm` files next to it).
3. In `.env` on the server (copy `.env.production` first):
   ```bash
   cp .env.production .env
   ```
   Then edit these values:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.com
   APP_KEY=base64:...            # run: php artisan key:generate
   DB_CONNECTION=sqlite
   DNA_DB_DATABASE=/home/USER/duasandaamal/database/dna_gu_final.sqlite
   ```
   Use an absolute path for `DNA_DB_DATABASE` if the host runs the app from another folder.
4. Run once (SSH or hosting terminal):
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan migrate --seed --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
5. Open `https://your-domain.com/admin/login`, sign in, and change the default password.

Notes:
- The SQLite files are inside `database/`, which is outside `public/`, so the browser cannot download them directly.
- Use **Backup Database** before big changes; it downloads a consistent copy of `dna_gu_final.sqlite`.
- MySQL is not needed. If you later move to MySQL, update `DB_*` and keep `dna` on SQLite.
