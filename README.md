# NfxAdminTwoFactor

Zweiter Faktor für die Shopware-Administration. Nach dem richtigen Passwort verlangt der Shop einen 6-stelligen Code: aus einer Authenticator-App oder per Mail. Ein gestohlenes Passwort allein reicht dann nicht mehr für das Backend.

| | |
|---|---|
| Shopware | 6.6 und 6.7 (getestet mit 6.6.10.5 und 6.7.2.2) |
| Abhängigkeiten | keine (TOTP ist im Plugin selbst gebaut) |
| Administration-Build | nicht nötig |
| Status | Prototyp |

## Inhalt

- [Warum dieses Plugin](#warum-dieses-plugin)
- [Was der Benutzer sieht](#was-der-benutzer-sieht)
- [Was nicht betroffen ist](#was-nicht-betroffen-ist)
- [Voraussetzungen](#voraussetzungen)
- [Installation](#installation)
- [Authenticator-App einrichten](#authenticator-app-einrichten)
- [Notschalter](#notschalter)
- [Update und Deinstallation](#update-und-deinstallation)
- [Technik](#technik)
- [Gespeicherte Daten](#gespeicherte-daten)
- [Protokoll](#protokoll)
- [Grenzen](#grenzen)
- [Aufbau](#aufbau)
- [Getestet](#getestet)

## Warum dieses Plugin

Shopware schützt das Backend nur mit Benutzername und Passwort. Wer das Passwort hat, zum Beispiel aus einem Datenleck oder einem Phishing-Angriff, ist Administrator.

Andere 2FA-Plugins prüfen den Code nur beim normalen Login. Shopware kennt aber eine zweite Anmeldung mit `scope=user-verified` („Passwort bestätigen“). Diese lassen solche Plugins ohne Code durch. Ein `user-verified`-Token ist ein volles Admin-Token: Damit kann man Benutzer lesen und Integrationen anlegen. Mit nur dem Passwort kommt man also am zweiten Faktor vorbei.

Dieses Plugin sitzt deshalb direkt an der Passwortprüfung von Shopware. Es greift bei jedem Passwort-Login, auch bei `user-verified`.

## Was der Benutzer sieht

1. Der Benutzer gibt wie immer Benutzername und Passwort ein.
   - Bei falschem Passwort kommt die normale Fehlermeldung von Shopware. Es gibt keinen Code und keine Mail.
2. Stimmt das Passwort, zeigt die Login-Seite das Feld „Bestätigungscode“.
   - **Mit eingerichteter Authenticator-App:** Der Benutzer gibt den Code aus der App ein.
   - **Ohne App:** Der Shop schickt einen Code an die Mailadresse des Admin-Benutzers. Die Mail nennt den Shop, den Code und die IP-Adresse der Anmeldung.
3. Mit dem richtigen Code ist der Benutzer angemeldet.
   - Bei falschem Code kommt „Der Code ist falsch oder abgelaufen.“
   - Ist der Mail-Code verfallen, geht die Seite zurück zur Anmeldung. Ein neuer Login schickt einen neuen Code.
   - „Zurück zur Anmeldung“ bricht den Vorgang ab.
4. „Passwort bestätigen“ im Backend, zum Beispiel beim Bearbeiten eines Benutzers, braucht keinen neuen Code. Das gilt nur, wenn der Benutzer schon angemeldet ist. Ein `user-verified`-Login von außen ohne eigene Sitzung braucht einen Code.

| | App-Code | Mail-Code |
|---|---|---|
| Gültig | 30 Sekunden, ±1 Schritt Uhrabweichung | 10 Minuten |
| Mehrfach nutzbar | nein, jeder Code gilt einmal | nein, jeder Code gilt einmal |
| Falsche Versuche | unbegrenzt, jeder einzeln abgelehnt | nach 5 Fehlversuchen verfällt der Code |
| Gespeichert | Schlüssel der App | nur ein Hash des Codes |

## Was nicht betroffen ist

- **Integrationen** (`client_credentials`, z. B. ERP, Warenwirtschaft, Apps): melden sich weiter ohne Code an.
- **Laufende Sitzungen** (Refresh-Token): Wer beim Installieren schon angemeldet ist, bleibt angemeldet, bis die Sitzung abläuft. Wer alle sofort abmelden will, leert danach die Tabelle `refresh_token`.
- **Kundenkonten im Shop** (Storefront): nicht betroffen, das Plugin gilt nur für Admin-Benutzer.

## Voraussetzungen

- Jeder Admin-Benutzer hat eine Mailadresse, die er auch liest. Ohne Mailadresse und ohne App kann er sich nicht mehr anmelden.
- Der Shop verschickt Mails (Mailer in den Systemeinstellungen). Kann der Shop die Mail nicht senden, lehnt er die Anmeldung ab. So kommt niemand ohne Code durch.
- Serverzugang (SSH) für Installation, App-Einrichtung und Notschalter.

## Installation

Ordner nach `custom/plugins/NfxAdminTwoFactor` kopieren, dann:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate NfxAdminTwoFactor
bin/console cache:clear
```

Ab jetzt braucht jeder Admin-Benutzer einen Code. Solange keine App eingerichtet ist, kommt er per Mail.

Empfehlung: Erst auf einer Stage installieren, dort mit einem eigenen Admin-Benutzer anmelden und den Mail-Code prüfen. Erst danach auf Live.

Hinweis für macOS: `tar` legt `._*`-Dateien an, die die Migration brechen. Beim Packen `COPYFILE_DISABLE=1` setzen oder die Dateien auf dem Server löschen.

## Authenticator-App einrichten

Passende Apps: Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden und jede andere App nach RFC 6238.

```bash
bin/console nfx:2fa:totp <benutzername> --issuer "Mein Shop"
```

- Der Befehl gibt einen `otpauth://`-Link aus. Diesen in einen QR-Code umwandeln und mit der App scannen, oder den Schlüssel aus dem Link in der App von Hand eingeben.
- `--issuer` ist der Name, unter dem der Eintrag in der App steht. Standard: `Shopware`.
- Den Link sicher an den Benutzer geben, nicht per Mail oder Chat. Wer den Link hat, kann Codes erzeugen.
- Ab sofort bekommt dieser Benutzer keine Mail-Codes mehr, nur noch die App gilt.

**App entfernen** (z. B. Handy verloren oder neues Handy):

```bash
bin/console nfx:2fa:totp <benutzername> --remove
```

Danach meldet sich der Benutzer wieder mit Code per Mail an. Für ein neues Handy die App danach neu einrichten. Der alte Schlüssel gilt dann nicht mehr.

## Notschalter

Für den Fall, dass niemand mehr ins Backend kommt, zum Beispiel weil der Mailversand ausfällt.

In die `.env` oder `.env.local` des Shops schreiben:

```
NFX_2FA_DISABLED=1
```

Dann gilt wieder die normale Anmeldung ohne Code. Das Protokoll vermerkt jede solche Anmeldung als Warnung. Nach dem Problem die Zeile wieder entfernen.

Wenn der Shop eine kompilierte `.env.local.php` nutzt (`composer dump-env`), gehört der Wert dort hinein.

## Update und Deinstallation

Update: neue Version nach `custom/plugins/NfxAdminTwoFactor` kopieren, dann

```bash
bin/console plugin:update NfxAdminTwoFactor
bin/console cache:clear
```

Deinstallation:

```bash
bin/console plugin:uninstall NfxAdminTwoFactor
bin/console cache:clear
```

Danach gilt wieder die normale Anmeldung. Die Tabelle `nfx_admin_two_factor` bleibt stehen. Bei einer neuen Installation sind die eingerichteten Apps also noch da. Wer sie ganz entfernen will, löscht die Tabelle von Hand.

## Technik

Das Plugin dekoriert den Dienst `Shopware\Core\Framework\Api\OAuth\UserRepository`. Shopware fragt diesen Dienst bei jedem Login mit `grant_type=password` nach dem Benutzer.

1. Erst prüft Shopware Benutzer und Passwort wie immer. Ist das Passwort falsch, endet der Vorgang dort.
2. Bei anderen Anmeldearten (`client_credentials`, `refresh_token`) tut das Plugin nichts.
3. Bei `scope=user-verified` mit gültigem Zugriffstoken desselben Benutzers lässt es ohne Code durch („Passwort bestätigen“).
4. Sonst liest es den Code aus dem Feld `nfx_otp` der Anfrage an `/api/oauth/token`.
   - App eingerichtet: Prüfung gegen die App.
   - Keine App und kein Code: neuer Mail-Code, Antwort „Code nötig“.
   - Keine App, Code da: Prüfung gegen den Mail-Code.

### Anmeldung über die API

Für Skripte, die sich mit Benutzer und Passwort anmelden (nicht für Integrationen):

```bash
# 1. Ohne Code: 401, bei Mail-Verfahren kommt jetzt die Mail
curl -X POST https://shop.example/api/oauth/token \
  -H 'Content-Type: application/json' \
  -d '{"grant_type":"password","client_id":"administration","scope":"write","username":"…","password":"…"}'

# 2. Mit Code
curl -X POST https://shop.example/api/oauth/token \
  -H 'Content-Type: application/json' \
  -d '{"grant_type":"password","client_id":"administration","scope":"write","username":"…","password":"…","nfx_otp":"123456"}'
```

Automatische Abläufe sollten eine Integration nutzen statt eines Admin-Benutzers. Integrationen brauchen keinen Code.

### Antworten

| HTTP | Kennung im Fehler | Bedeutung |
|---|---|---|
| 400 | Shopware-Standard | Benutzername oder Passwort falsch |
| 401 | `nfx-otp-totp` | Passwort richtig, App-Code fehlt |
| 401 | `nfx-otp-mail` | Passwort richtig, Mail-Code verschickt |
| 401 | `nfx-otp-wrong-totp` | App-Code falsch oder schon benutzt |
| 401 | `nfx-otp-wrong-mail` | Mail-Code falsch |
| 401 | `nfx-otp-wrong-mail-expired` | Mail-Code abgelaufen oder 5 Fehlversuche |
| 401 | `nfx-otp-wrong-mail-failed` | Mail konnte nicht verschickt werden |
| 401 | `nfx-otp-wrong-no-mail` | Benutzer hat keine Mailadresse |
| 200 | – | angemeldet |

### Codefeld auf der Login-Seite

Auf der Login-Seite lädt Shopware keine Plugin-Skripte. Das Plugin erweitert deshalb das Seiten-Template der Administration (`administration_login_scripts`) und überschreibt dort die Komponente `sw-login-login`.

- Shopware 6.7: Registrierung über `window._swLoginOverrides`.
- Shopware 6.6: Registrierung direkt nach dem Laden der Administration.
- Für „Passwort bestätigen“ schickt die Seite das eigene Zugriffstoken mit. Daran erkennt das Plugin die eigene Sitzung.

## Gespeicherte Daten

Eigene Tabelle `nfx_admin_two_factor`, eine Zeile je Benutzer:

| Spalte | Inhalt |
|---|---|
| `user_id` | Admin-Benutzer; wird ein Benutzer gelöscht, löscht die Datenbank die Zeile mit |
| `totp_secret` | Schlüssel der Authenticator-App (leer ohne App) |
| `totp_last_step` | zuletzt benutzter App-Code, damit er kein zweites Mal gilt |
| `mail_code_hash` | Hash des aktuellen Mail-Codes, nach erfolgreicher Anmeldung gelöscht |
| `mail_code_expires` | Ablaufzeit des Mail-Codes (UTC) |
| `mail_code_attempts` | Fehlversuche für den aktuellen Mail-Code |

Die Daten liegen bewusst nicht in Custom Fields. Custom Fields kann jeder Admin über die API lesen, diese Tabelle nicht.

## Protokoll

Das Plugin schreibt ins normale Shopware-Log (`var/log/`), Zeilen beginnen mit `nfx 2FA:`.

- Info: Anmeldung mit App-Code, Anmeldung mit Mail-Code, Mail-Code verschickt.
- Warnung: falscher App-Code, falscher Mail-Code, Anmeldung mit aktivem Notschalter.
- Fehler: Mail nicht verschickt, Benutzer ohne Mailadresse.

Codes und Passwörter stehen nie im Log, nur der Benutzername.

## Grenzen

- **Prototyp:** Getestet auf Testshops, noch nicht lange im Einsatz. Vor Live immer erst auf einer Stage mit einem eigenen Admin-Benutzer prüfen.
- **Einrichtung nur per Konsole:** Es gibt keine Oberfläche im Backend für die App. Ein Benutzer kann seine App nicht selbst einrichten.
- **Mail-Code wird neu erzeugt:** Jeder Login mit richtigem Passwort ohne Code erzeugt einen neuen Mail-Code und setzt die Fehlversuche zurück. Dafür braucht man aber das Passwort.
- **App-Schlüssel im Klartext:** `totp_secret` liegt lesbar in der Datenbank, wie bei TOTP üblich. Wer die Datenbank lesen kann, kann App-Codes erzeugen.
- **Mail als zweiter Faktor:** Wer das Postfach des Benutzers hat, hat auch den Code. Die Authenticator-App ist deshalb sicherer.
- **Bestehende Sitzungen** bleiben nach der Installation gültig, bis sie ablaufen (siehe oben).

## Aufbau

| Datei | Aufgabe |
|---|---|
| `src/NfxAdminTwoFactor.php` | Plugin-Klasse |
| `src/Auth/SecondFactorUserRepository.php` | Decorator auf den OAuth-`UserRepository`, prüft App- oder Mail-Code, verschickt die Mail |
| `src/Auth/Totp.php` | TOTP nach RFC 6238 (SHA1, 30 Sekunden, 6 Stellen) ohne Fremdbibliothek |
| `src/Command/TotpCommand.php` | Konsolenbefehl `nfx:2fa:totp` zum Einrichten und Entfernen der App |
| `src/Migration/Migration1763030000AdminTwoFactor.php` | legt die Tabelle `nfx_admin_two_factor` an |
| `src/Resources/config/services.xml` | registriert Decorator und Befehl |
| `src/Resources/views/administration/index.html.twig` | Codefeld auf der Login-Seite |

## Getestet

Mit Shopware 6.6.10.5 und 6.7.2.2, alle Fälle gleich. Fälle 1–19 über die API, dazu das Codefeld im Browser.

| # | Fall | Ergebnis |
|---|---|---|
| 1 | falsches Passwort | 400, keine Mail |
| 2 | richtiges Passwort ohne Code | 401 „Code nötig“, Mail kommt |
| 3 | falscher Mail-Code | 401 |
| 4 | richtiger Mail-Code | 200 |
| 5 | derselbe Mail-Code noch einmal | 401 |
| 6 | `scope=user-verified` ohne Code | 401 |
| 7 | falsches Passwort mit gültigem Code | 400 |
| 8 | richtiger Mail-Code nach 5 Fehlversuchen | 401 (verfallen) |
| 9 | App eingerichtet, ohne Code | 401 „App-Code nötig“, keine Mail |
| 10 | falscher App-Code | 401 |
| 11 | richtiger App-Code | 200 |
| 12 | derselbe App-Code noch einmal | 401 |
| 13 | `scope=user-verified` mit App, ohne Code | 401 |
| 14 | Passwort bestätigen mit eigener Sitzung | 200 |
| 15 | … mit Sitzung eines anderen Benutzers | 401 |
| 16 | … mit erfundenem Token | 401 |
| 17 | … ohne Token | 401 |
| 18 | eigene Sitzung, aber normaler Login | 401 |
| 19 | eigene Sitzung, falsches Passwort | 400 |
| – | Integration (`client_credentials`) | 200 ohne Code |
| – | Notschalter an / aus | Token ohne Code / 401 |
