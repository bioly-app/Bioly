# 9. Sicherheit

Diese Regeln gelten für **jede** Änderung. Sie sind der Grund, warum Bioly ohne Plugins und Zusatzdienste sicher bleibt.

## Die elf Regeln

1. **Eingaben nie vertrauen.** Was der Browser schickt, prüft der Server immer selbst, auch wenn der Editor es schon geprüft hat.
2. **Ausgaben maskieren.** Twig macht das automatisch. `|raw` nur für HTML, das Bioly selbst erzeugt oder bereinigt hat (Icons, Rechtstexte).
3. **Kein Inline-JavaScript, keine `style`-Attribute** im HTML. Die Content-Security-Policy blockiert beides. Farben aus Daten setzt JavaScript über `element.style`, das ist erlaubt.
4. **Jedes Formular mit CSRF-Schutz:** `{{ m.csrf() }}` im Formular, bei `fetch` der Header `X-CSRF-Token`.
5. **SQL nur mit Platzhaltern** und nur in Repositories.
6. **Uploads neu aufbauen,** nicht nur prüfen: Bilder neu kodieren, SVGs über `SvgSanitizer`.
7. **Dateinamen selbst vergeben,** nie den Namen des Nutzers als Pfad verwenden.
8. **Weiterleitungen nur innerhalb von Bioly,** nie zu einer Adresse aus der Anfrage.
9. **Links prüfen:** nur `https`, `http`, `mailto`, `tel`. Nie `javascript:`.
10. **Geheimnisse verschlüsselt** speichern (SMTP-Passwort), Passwörter nur als Hash, IP-Adressen nur als HMAC.
11. **Die eigene Adresse nie aus der Anfrage nehmen.** Der Host-Header kommt vom Besucher. Links nach außen (E-Mails) baut Bioly nur aus der gespeicherten Seitenadresse: `$services->siteUrl()`.

## Wo die Schutzmechanismen sitzen

| Schutz | Datei |
| --- | --- |
| Sicherheits-Header und CSP | `src/Http/Middleware/SecurityHeaders.php`, als äußerste Schicht in `src/Kernel.php`, damit auch Fehlerseiten sie tragen |
| Unbekannte Backend-Adressen verhalten sich wie vorhandene (Login bzw. 401) | `src/Http/Routes.php` (letzte Route der Admin-Gruppe) |
| Versteckte Dateien, Ordner und alles, was der Server selbst sperrt (`ErrorDocument 403`), bekommen die Bioly-404 statt der Hoster-Fehlerseite | `public/.htaccess` |
| HSTS, auf Wunsch mit Subdomains; `security.txt` nur mit eingetragenem Kontakt | `SecurityHeaders.php`, `SiteController::securityTxt()`, Einstellungen in `data/config.php` (siehe unten) |
| Altersabfrage bei Multilinks: der Server gibt die Links erst nach Bestätigung heraus. Die Bestätigung ist eine Angabe des Browsers (Header `X-Bioly-Age-Confirmed`), kein Altersnachweis. Sie ist bewusst nur ein Hinweis, wie bei Altersabfragen üblich | `src/Http/Controller/Controller.php`, `public/assets/js/multilink.js` |
| Login-Pflicht fürs Backend | `src/Http/Middleware/RequireLogin.php` |
| CSRF, Sitzung | `src/Support/Session.php` |
| Login-Sperre (pro IP streng, pro Konto locker), Sitzungsdauer (1 h inaktiv, höchstens 12 h) | `src/Service/Auth.php`, Grenzen in `config/settings.php` |
| Passwortregeln (NIST: 15 bis 128 Zeichen, nichts leicht zu Erratendes) | `src/Support/PasswordPolicy.php` |
| Warnung vor dem Abmelden, Sitzung am Leben halten | `public/assets/js/backend/session.js` |
| Session-Cookie (`__Host-` bei HTTPS, HttpOnly, SameSite) | `src/Support/Session.php` |
| Seitenadresse für E-Mail-Links | `src/Support/SiteUrl.php` |
| SVG-Bereinigung, eigene IDs pro Datei | `src/Support/SvgSanitizer.php` |
| Bremse für Multilinks (20 Abrufe pro Minute und Adresse, Adresse nur als HMAC gespeichert) | `src/Service/RateLimiter.php`, Tabelle `rate_hits` |
| Feldprüfung der Module | `src/Module/Validator.php` |
| Updates nur signiert (Ed25519, öffentlicher Schlüssel in `PublicKey.php`), jede Datei gegen ihre Prüfsumme, keine Pfade außerhalb von `bioly/` | `src/Update/Package.php` |
| Kein Update in der Entwicklungsumgebung, Backup vor jedem Update, Rücksprung bei Fehlern | `src/Update/Updater.php`, `src/Http/Middleware/RunAfterUpdate.php` |
| Hochgeladene Backups: nur Datenbank und Mediendateien, keine Programmdateien; Konto und Mail-Einstellungen bleiben beim Wiederherstellen | `src/Update/Backups.php` |
| Unsignierte Test-ZIPs nur auf der Testseite (`BIOLY_ALLOW_UNSIGNED_UPDATES`) | `docker-compose.yml`, `Services::allowUnsignedUpdates()` |

## Server-Einstellungen in `data/config.php`

Die Datei legt der Installer an, sie enthält den geheimen Schlüssel. Zwei Einstellungen tragen Betreiber bei Bedarf selbst dort ein (z. B. im Dateimanager des Hosters), weil sie zum Server gehören und nicht zur Seite:

```php
return array (
  'key' => '…',                              // nicht ändern
  'hsts_include_subdomains' => true,         // HSTS gilt auch für alle Subdomains
  'security_contact' => 'security@example.org', // erzeugt /.well-known/security.txt
);
```

- `hsts_include_subdomains`: nur einschalten, wenn **jede** Subdomain der Domain HTTPS kann. Browser merken sich das ein Jahr lang. Standard: aus.
- `security_contact`: E-Mail-Adresse oder `https://`-Adresse, an die Sicherheitslücken gemeldet werden. Ohne Eintrag gibt es keine `security.txt` (404).

## Datenschutz: was Bioly speichert

Die Betreiber schreiben Impressum und Datenschutzerklärung selbst. Was Bioly selbst verarbeitet, steht als fertiger Baustein im Backend unter Rechtliches > Datenschutz (Text: `legal.block.text` in `lang/*.json`). Der Bereich ist aufklappbar und lässt sich kopieren oder an den eigenen Text anhängen. Ob er in der Datenschutzerklärung steht, prüfen die Betreiber selbst.

| Was | Wo | Wie lange |
| --- | --- | --- |
| Keine Cookies auf der Linkseite | öffentliche Routen starten keine Session (`Routes.php`) | |
| Login-Cookie `bioly_session` | nur im Backend, technisch notwendig | bis zum Abmelden, höchstens 12 Stunden |
| Bestätigte Altersabfrage | `sessionStorage` im Browser (`multilink.js`) | bis der Tab geschlossen wird |
| IP beim Nachladen von Linklisten | Tabelle `rate_hits`, nur als HMAC (`RateLimiter`) | eine Minute, gelöscht bei der nächsten Anfrage |
| Fehler | `data/logs/app.log`: Zeit, Methode, Pfad, Fehlermeldung, keine IP | bis zum Löschen |
| Externe Dienste | keine: Schriften, Bilder und Icons kommen vom eigenen Server | |
| Update-Suche | der Server fragt GitHub nach der neuesten Version; übertragen wird nur die Adresse des Servers, keine Daten von Besuchern. Abschaltbar unter Updates | einmal am Tag |

Wer etwas daran ändert, z. B. ein Cookie oder einen externen Dienst einführt, passt den Baustein in `lang/*.json` und diese Tabelle mit an.

## Vor jedem Pull Request

- `make check` ohne Fehler
- Keine Zugangsdaten, Schlüssel oder Testdaten im Commit
- Sicherheitslücken nicht öffentlich melden, sondern an die Adresse in `SECURITY.md`
