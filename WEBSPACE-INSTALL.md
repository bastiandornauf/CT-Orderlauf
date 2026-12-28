# CT-Orderlauf auf dem Webspace installieren (Kurzanleitung)

Diese Anleitung ist bewusst generisch: Bei deinem Hoster heißen die Menüs oft „MySQL“, „Subdomain“ oder „Document Root“ ähnlich.

## Fact Sheet: Was der Webspace können muss

Zum Abhaken beim Hoster oder im Paketvergleich.

| Kategorie | Anforderung | Details |
|-----------|-------------|---------|
| **PHP** | **8.2+** (empfohlen: aktuelle 8.3/8.4) | Älter als 8.2 wird nicht unterstützt. |
| **Erweiterung** | **`pdo_mysql`** (PDO + MySQL-Treiber) | Ohne diese Extension keine Datenbankanbindung. Zuerst im Panel aktivieren; siehe auch README-Hinweis zu fehlender Extension. |
| **Erweiterung** | **`mbstring`** | Für PDF- und Textverarbeitung mit Umlauten (`PdfService`, Zeichenketten); fehlt sie, können u. a. PDFs oder Sonderzeichen Probleme machen. |
| **Erweiterung** | **`json`** | In PHP 8 standardmäßig dabei. |
| **Erweiterung** | **`session`** | Für Login; in PHP üblich eingebaut. |
| **Datenbank** | **MySQL 8** oder **MariaDB ≥ 10.6** | Eine leere Datenbank + Benutzer mit Rechten auf diese DB; Host oft `localhost` oder ein Hoster-Hostname. |
| **Webserver** | **URL-Rewrite** | **Apache:** `mod_rewrite` + `.htaccess` erlaubt (`AllowOverride` mind. `FileInfo`). **Nginx:** eigene `try_files`/Rewrite-Regel auf `public/index.php` (nicht im Repo dokumentiert – beim Hoster oder Admin nach Vorlage fragen). |
| **Document Root** | Zeigt auf **`public/`** | Nicht auf das Projektroot; sonst Pfad- und Asset-Fehler. |
| **HTTPS** | **Empfohlen / faktisch nötig für PWA** | Service Worker und moderne Cookies: Produktion unter TLS. |
| **Composer** | **Nicht nötig** auf dem Server | Autoload über `app/` (siehe `config/bootstrap.php`). |
| **SSH / Cron** | **Nicht nötig** | Reiner FTP/SFTP-Upload reicht; Cronjobs werden nicht verwendet. |
| **Schreibrechte** | **Projektordner beschreibbar** (nur für den Posteingang) | Der Posteingang legt Mail-Anhänge unter `storage/inbox/` ab (neben `app/`, nicht unter `public/`). Sonst schreibt die App nichts ins Dateisystem. |
| **Speicher / Limits** | **Übliche Shared-Hosting-Werte** | Sehr große CSV-Imports können an `upload_max_filesize` / `post_max_size` / `max_execution_time` stoßen – bei Bedarf im Panel erhöhen. |

**Kurz in einem Satz:** PHP **8.2+** mit **`pdo_mysql`** und **`mbstring`**, **MySQL/MariaDB**, Webserver mit **Rewrite** und **Document Root auf `public/`**, idealerweise **HTTPS**.

---

## Voraussetzungen

- **PHP 8.2 oder höher** mit **PDO MySQL** (`pdo_mysql`) und **`mbstring`**
- **MySQL 8** (oder kompatibel, z. B. MariaDB 10.6+)
- **Apache** mit `mod_rewrite` **oder** Nginx mit eigener Rewrite-Regel auf `public/index.php`
- **HTTPS** für Produktion empfohlen (für PWA praktisch erforderlich)

Es wird **kein Composer** auf dem Server benötigt, wenn du das Projekt lokal oder in CI ohne `vendor/` auslieferst (Autoload nutzt die PHP-Dateien unter `app/`).

---

## 1. Datenbank anlegen

1. Im Hoster-Control-Panel eine **neue MySQL-Datenbank** anlegen (Name merken, z. B. `usr_xyz_ctorder`).
2. Einen **DB-Benutzer** anlegen oder verwenden und dem Benutzer **alle Rechte auf genau diese Datenbank** geben.
3. **Host** notieren – oft `localhost`, bei manchen Anbietern ein eigener Hostname wie `mysql12.anbieter.de`.
4. **Port** meist `3306` (nur ändern, wenn der Hoster etwas anderes vorgibt).

---

## 2. Dateien hochladen

1. Das **komplette Projektverzeichnis** auf den Webspace legen (FTP, SFTP, Git Deploy, ZIP – wie du magst).
2. Wichtig: Die App erwartet, dass der **Document Root (Webroot)** auf den Ordner **`public/`** zeigt.

**Variante A (empfohlen):** Document Root im Panel auf `…/CT-Orderlauf/public` stellen.

**Variante B:** Projekt liegt unter `htdocs/ct/` und du kannst den Root nicht ändern – dann entweder Subdomain mit Root auf `public/` oder eine **Rewrite-Weiterleitung** von `public/` aus dokumentieren ( beim Hoster nachfragen).

3. **Nicht** unbedingt nötig auf dem Server: `.git/`, `docker/`, lokale `.venv`, große Excel-Dateien aus `project guidelines` – können weggelassen werden, schaden aber meist nicht.

---

## 3. Konfiguration: `.env` anlegen

Im **Projektroot** (eine Ebene **über** `public/`, dort wo auch `app/`, `config/` liegen) eine Datei **`.env`** anlegen – **nicht** unter `public/`, damit sie nicht aus dem Web erreichbar ist.

Inhalt (Werte durch deine echten Zugangsdaten ersetzen):

```env
APP_ENV=production
APP_DEBUG=0

DB_HOST=localhost
DB_PORT=3306
DB_NAME=deine_datenbank
DB_USER=dein_db_user
DB_PASS=dein_sicheres_passwort

SESSION_NAME=ct_orderlauf_session
```

- **`DB_HOST`:** wie vom Hoster angegeben (`localhost` oder Remote-Host).
- **`APP_DEBUG=0`** in Produktion lassen.
- **`SESSION_NAME`:** nur ändern, wenn du mehrere Apps auf derselben Domain betreibst und Kollisionen vermeiden willst.

Alternativ kann der Hoster Umgebungsvariablen setzen – dieselben Namen wie oben (`DB_HOST`, `DB_NAME`, …) werden in `config/bootstrap.php` ausgewertet.

---

## 4. Datenbank-Schema (und optional Daten) importieren

Per **phpMyAdmin**, **Adminer** oder SSH:

1. **`database/schema.sql`** in die angelegte Datenbank importieren (legt Tabellen und den Standard-User an).
2. Optional: **`database/seed.sql`** importieren, falls du die Beispiel-/Excel-Daten nutzen willst.
3. Falls du schon einmal lokal migriert hast: die Dateien unter **`database/migrations/`** in sinnvoller Reihenfolge ausführen (nur nötig, wenn du bestehende Daten anpassen willst; frische Installation reicht meist mit `schema.sql` + optional `seed.sql`).

**Erster Login (Standard aus Schema):**

- Benutzer: `admin`
- Passwort: `admin123`

→ **Sofort nach dem ersten Login** unter einer sicheren Verbindung das Passwort ändern (Profil/Passwort ändern, falls vorhanden, oder direkt in der DB – je nachdem, was die App anbietet).

---

## 5. Berechtigkeiten (chmod)

Typisch auf Linux-Webspaces:

- Verzeichnisse: **`755`**
- Dateien: **`644`**
- **`.env`:** wenn möglich **`600`** (nur dein FTP/SFTP-User darf lesen)

Die App schreibt nur für den **Posteingang** ins Projektverzeichnis: `storage/inbox/` (wird beim ersten Abruf angelegt, samt `storage/.htaccess` mit „Require all denied“). Klappt das nicht, den Ordner `storage/` per SFTP anlegen und für PHP beschreibbar machen (meist `755` reicht, sonst `775`).

---

## 6. Apache: `public/.htaccess`

Im Ordner **`public/`** liegt eine **`.htaccess`** mit URL-Rewrite. Dafür muss **`AllowOverride`** mindestens **`FileInfo`** (oder `All`) sein, damit die Regeln greifen.

Liegt die App in einem **Unterordner** (z. B. `https://domain.de/orderlauf/`), muss in **`public/.htaccess`** die Zeile **`RewriteBase`** angepasst werden, z. B.:

```apache
RewriteBase /orderlauf/
```

(Exakten Pfad vom Webroot bis zu `public/` klären – oft nur ein Slash `/` wenn der vHost direkt auf `public/` zeigt.)

---

## 7. Kurz-Checkliste nach dem Deploy

- [ ] Aufruf der Startseite lädt ohne PHP-Fehler.
- [ ] Login funktioniert.
- [ ] Admin-Passwort geändert.
- [ ] Einstellungen (App-Name, ggf. Firmendaten für PDF, Mail-CC, Testbetrieb) geprüft.
- [ ] **HTTPS** aktiv.
- [ ] Optional: PWA/Service Worker testen (HTTPS erforderlich).

---

## 8. Häufige Probleme

| Symptom | Mögliche Ursache |
|--------|-------------------|
| 500 / weiße Seite | PHP-Version zu alt; `pdo_mysql` fehlt; falscher Document Root |
| PDF-Fehler / Encoding | `mbstring` fehlt oder ist deaktiviert |
| DB-Verbindungsfehler | Falsche `DB_HOST` / `DB_NAME` / User / Passwort in `.env` |
| CSS/JS 404 | Document Root zeigt nicht auf `public/` |
| Schöne URLs gehen nicht | `mod_rewrite` aus; `.htaccess` ignoriert; `RewriteBase` falsch |
| **`/inventory` → 404** | **`public/index.php` und `config/routes.php` nicht deployt** (nur `app/` reicht nicht); oder alter Stand ohne Inventur-Routen |

### Inventur nach Update (Deploy-Check)

Die Inventur braucht **mehr als den Ordner `app/`**. Mindestens hochladen:

| Pfad | Zweck |
|------|--------|
| `config/routes.php` | Routen inkl. `/inventory`, `/api/inventory/payload` |
| `public/index.php` | lädt `config/routes.php` |
| `app/Controllers/InventoryController.php` | |
| `app/Controllers/InventoryApiController.php` | |
| `app/Helpers/ValuationPrice.php` | |
| `app/Views/pages/inventory/` | `index.php`, `round.php`, `finalize.php` |
| `app/Views/partials/inventory-stepper.php` | |
| `app/Views/partials/header.php` | Menüpunkt Inventur |
| `public/assets/js/inventory-*.js` | + `main.js`, `api.js`, `storage.js` |
| `public/assets/css/app.css` | |
| `public/sw.js` | Cache v24+ |
| `app/Data/ANLEITUNG.md` | Hilfe-Seite (Kopie der Anleitung, mit `app/` deployen) |
| `docs/ANLEITUNG.md` | optional, falls vorhanden |
| `app/Services/CsvImportService.php` | Import inkl. `bewertungspreis`, Typ **Bewertungspreise** |
| `app/Controllers/ExportController.php` | Export `/export/items` (inkl. Spalte `bewertungspreis`) |

**Schnelltest auf dem Server:** In `config/routes.php` muss die Zeile `'/inventory' =>` vorkommen.  
Wenn `/order/round` geht, `/inventory` aber 404 liefert, fehlen fast immer die neuen Routen-Dateien.

### Gemeinsame Sammlung „Neue Artikel“ (Deploy-Check)

Damit die Freitext-Artikel **aller Nutzer** in einem Topf landen, liegt die Sammlung in der Datenbank. Bei einer bestehenden Installation ist das ein **Pflicht-Schritt in phpMyAdmin**:

1. `database/migrations/20260916_pending_items.sql` ausführen (legt die Tabelle `pending_items` an).
2. Falls noch nicht erledigt: `database/migrations/20260605_users_display_name.sql` ausführen – die Spalte `display_name` wird für den Namen „zuletzt erfasst von“ und die Mail-Platzhalter gebraucht.

Zusätzlich hochladen:

| Pfad | Zweck |
|------|--------|
| `app/Repositories/PendingItemRepository.php` | |
| `app/Controllers/PendingItemApiController.php` | |
| `config/routes.php` | Routen `/api/pending-items`, `.../sync`, `.../resolve` |
| `public/assets/js/pending-sync.js` | Abgleich Gerät → Server |
| `public/assets/js/api.js`, `storage.js`, `order-pages.js`, `inventory-pages.js` | |
| `app/Views/pages/items/pending.php` | |
| `public/sw.js` | Cache v39+ |

**Schnelltest:** Als Administrator `/items/pending` öffnen – die Seite muss ohne Fehlermeldung laden. Als Nutzer mit „Nur Bestellen“ muss `/items/pending` auf die Startseite umleiten, während dessen Freitext-Artikel beim Öffnen der Kontrolle trotzdem in der Sammlung erscheinen.

---

### Alias, Lieferantenartikel, Preise und Datenpflege (Deploy-Check)

1. **Vorher** frischen DB-Export ziehen (phpMyAdmin → Exportieren) und unter `~/Backups/orderlauf/` ablegen.
2. In phpMyAdmin nacheinander ausführen (rein additiv – die bisherige Version läuft danach unverändert weiter):
   1. `database/migrations/20261029_items_alias_supplier_articles.sql`
   2. `database/migrations/20261029_supplier_article_prices.sql`
   3. `database/migrations/20261030_suppliers_has_skus.sql`
   4. `database/migrations/20261030_dedupe_decisions.sql`
   5. Datenpflege (nicht im Git, liegt unter `database/private/` bzw. `~/Backups/orderlauf/`): `20261029_data_transgourmet_ordersatz.sql`
3. Code hochladen (`app/`, `config/`, `public/`), `public/sw.js` mit Cache **v59+**. **Kein** `vendor/`.

**Schnelltest:** Artikel bearbeiten → unter einem Lieferanten „Bestelldaten“ aufklappen, Bezeichnung eintragen, speichern, erneut öffnen. Dort „Preis eintragen“ → Preis erscheint; neue Bestellrunde starten → Preiszeile unter dem Artikel.

### Posteingang (Deploy-Check)

1. **Vorher** frischen DB-Export ziehen.
2. In phpMyAdmin ausführen: `database/migrations/20261103_inbox_messages.sql` (rein additiv).
3. Code hochladen (`app/`, `config/`, `public/`), `public/sw.js` mit Cache **v60+**.
4. Mit Stammdaten- oder Admin-Konto **Menü → Posteingang** öffnen, unten unter *Einstellungen Posteingang* die eigenen Adressen eintragen → **Jetzt abrufen**.
   - Beim ersten Abruf werden die Mails der letzten 30 Tage geholt, höchstens 30 auf einmal. Gibt es mehr, einfach noch einmal abrufen.
   - Fehlermeldungen (Anmeldung, Schreibrechte `storage/`) stehen oben auf der Seite.
5. `storage/` gehört **nicht** ins Git und wird beim Hochladen nicht überschrieben (enthält die Anhänge).

---

### Beleg-Daten an Artikel-Vorschlägen (Deploy-Check)

1. In phpMyAdmin ausführen: `database/migrations/20261104_pending_items_receipt.sql` (rein additiv).
2. Code hochladen (`app/`, `public/`), `public/sw.js` mit Cache **v62+**.

---

### Bestellverlauf (Deploy-Check)

1. In phpMyAdmin ausführen: `database/migrations/20261203_order_archive.sql` (rein additiv).
2. Code hochladen (`app/`, `config/`, `public/`), `public/sw.js` mit Cache **v64+**.
3. **Schnelltest:** Bestellung laden, eine Menge eintragen, **Neu laden** bestätigen → mit Stammdaten-Konto **Menü → Bestellverlauf**: Eintrag „Nicht gesendet“.

---

### Standardbestellung (Deploy-Check)

1. In phpMyAdmin ausführen: `database/migrations/20261203_item_standing_orders.sql` (rein additiv) – **vor** dem Hochladen, sonst lässt sich der Artikel-Dialog nicht speichern.
2. Code hochladen (`app/`, `public/`), `public/sw.js` mit Cache **v65+**.
3. **Schnelltest:** Artikel bearbeiten → *Standardbestellung* Menge 2, Lieferant, Liefertag → speichern. Bestellung für einen passenden Tag laden → oben im Rundgang erscheint der Vorschlag.

---

### Standardbestellung (Deploy-Check)

1. In phpMyAdmin ausführen: `database/migrations/20261203_item_standing_orders.sql` (rein additiv) – **vor** dem Hochladen, sonst lässt sich der Artikel-Dialog nicht speichern.
2. Code hochladen (`app/`, `public/`), `public/sw.js` mit Cache **v65+**.
3. **Schnelltest:** Artikel bearbeiten → *Standardbestellung* Menge 2, Lieferant, Liefertag → speichern. Bestellung für einen passenden Tag laden → oben im Rundgang erscheint der Vorschlag.

---

### Schnellbestellung (Deploy-Check)

1. In phpMyAdmin ausführen: `database/migrations/20261228_suppliers_quick_order.sql` (rein additiv) – **vor** dem Hochladen, sonst lässt sich kein Lieferant speichern.
2. Code hochladen (`app/`, `public/`), `public/sw.js` mit Cache **v67+**.
3. **Schnelltest:** Lieferant mit Bestelltyp *Webshop* öffnen → **Schnellbestellung** anhaken → speichern. Bestellung mit einem Artikel mit Art.-Nr. bis zum Versand → **Schnellbestellung kopieren** liefert z. B. `2600037,4`.

---

## 9. Backup

Regelmäßig **MySQL-Dump** der Datenbank und eine Kopie von **`.env`** (ohne im öffentlichen Git zu committen) aufbewahren.

---

## 10. Rollback: zurück auf einen bekannten Stand

Es gibt keinen atomaren Deploy – hochgeladen wird per SFTP, Datei für Datei. Ein Rollback ist deshalb ein bewusster Ablauf und keine einzelne Aktion.

### Rückkehrpunkte

Jeder verifizierte Produktionsstand wird als Git-Tag `live-JJJJ-MM-TT` festgehalten. „Verifiziert“ heißt: Datei für Datei gegen den Webspace verglichen, nicht nur committet.

```bash
git tag -n99 -l 'live-*'          # vorhandene Rückkehrpunkte
```

Vor jedem größeren Deploy einen neuen Tag setzen und **vorher** prüfen, dass der lokale Stand dem Server entspricht:

```bash
T="…/www/bdornauf/orderlauf"
for d in app config public/assets/js public/assets/css; do
  diff -rq -x '.DS_Store' -x '._*' "$d" "$T/$d"
done
```

Leere Ausgabe = lokaler Stand und Produktion sind identisch, der Tag ist belastbar.

### Ablauf

1. Dateien des Zielstands in einen separaten Ordner auspacken – der Arbeitsbaum bleibt dabei unangetastet:

   ```bash
   mkdir -p /tmp/rollback && git archive live-2026-09-16 | tar -x -C /tmp/rollback
   ```

2. `app/`, `config/` und `public/` aus `/tmp/rollback` auf den Webspace kopieren. **`.env` niemals überschreiben** – die liegt nur auf dem Server.

3. **`CACHE`-Version in `public/sw.js` erhöhen, auch beim Rollback.** Das ist der unintuitive Teil: der alte Stand trägt eine niedrigere Cache-Version, und der bereits installierte Service Worker auf den Handys sieht darin keinen Grund, sein Bundle zu erneuern. Ohne Bump behalten die Geräte das fehlerhafte JavaScript. Also nicht auf `v39` zurück, sondern auf `v41` hoch.

4. Auf einem Gerät prüfen: Seite neu laden, danach Rundgang und Kontrolle öffnen.

### Zwei Fallen

**Datenbank-Migrationen sind nicht umkehrbar.** Migrationen fügen Spalten und Tabellen hinzu; älterer Code stört sich nicht daran und ignoriert sie einfach. Ein Rollback des Codes braucht deshalb **keinen** Rückbau der Datenbank – und sollte ihn auch nicht versuchen, sonst gehen Daten verloren.

**`DB_VERSION` in `public/assets/js/storage.js` darf bei UI-Arbeiten nicht steigen.** IndexedDB kann nicht heruntergestuft werden. Wird die Version erhöht und der Code später zurückgerollt, stehen die Geräte mit einer Datenbank da, die der ältere Code nicht mehr öffnen kann – das wäre ein Rollback, der die lokalen Erfassungen mitnimmt. Änderungen an `DB_VERSION` gehören ausschließlich in Commits, die auch fachlich ein Schema brauchen, niemals in reine UI-Änderungen.

---

*Stand: Projekt CT-Orderlauf – bei Abweichungen in `config/` oder Router bitte diese Datei anpassen.*
