# NfxAdminTwoFactor

![Version 0.4.2](https://img.shields.io/badge/Version-0.4.2-0870ff)
![Shopware ab 6.6.5 und 6.7](https://img.shields.io/badge/Shopware-6.6.5%2B%20%7C%206.7-189eff)
![PHP 8.2 und 8.3](https://img.shields.io/badge/PHP-8.2%20%7C%208.3-777bb4)
![85 von 85 Prüfungen je Version](https://img.shields.io/badge/Tests-85%20von%2085%20je%20Version-2ea44f)
![Keine Abhängigkeiten](https://img.shields.io/badge/Abh%C3%A4ngigkeiten-keine-lightgrey)

**Zweiter Faktor für die Shopware-Administration.** Nach dem richtigen Passwort verlangt der Shop einen 6-stelligen Code: aus einer Authenticator-App oder per Mail. Ein gestohlenes Passwort allein reicht dann nicht mehr für das Backend.

![Codefeld auf der Login-Seite](docs/screenshots/02-code-mail.png)

| | |
|---|---|
| Version | 0.4.2 |
| Shopware | 6.6 ab 6.6.5 und 6.7, siehe [Kompatibilität](#kompatibilität) |
| Abhängigkeiten | keine (TOTP und QR-Code sind im Plugin selbst gebaut) |
| Administration-Build | nicht nötig |
| Einrichtung | Installieren genügt. Ohne App kommt der Code per Mail. Die App richtet jeder Benutzer selbst im Profil ein, mit QR-Code. |
| Status | Prototyp, 85 automatische Prüfungen je Shopware-Version |

## Kompatibilität

| Shopware | Stand | Getestet mit |
|---|---|---|
| 6.7 | unterstützt | 6.7.2.2 (PHP 8.3) und 6.7.16.2 (PHP 8.2) |
| 6.6 ab 6.6.5 | unterstützt | 6.6.10.5 (PHP 8.3) und 6.6.10.32 (PHP 8.2) |
| 6.6.0 bis 6.6.4 | nicht unterstützt | – |
| 6.5 und älter | nicht unterstützt | – |

- **Warum erst ab 6.6.5:** Vor 6.6.5 hat die Login-Seite der Administration keinen Block für Skripte (`administration_login_scripts`). Ohne ihn erscheint kein Codefeld, und niemand kommt mehr ins Backend. 6.6.0 fehlt außerdem der Dienst `SymfonyBearerTokenValidator`, die Aktivierung würde den Shop stoppen. `composer.json` lässt deshalb erst 6.6.5 zu.
- **Shopware 6.5:** Dort fehlen derselbe Block, `window._swLoginOverrides` und der Dienst `SymfonyBearerTokenValidator` (6.5 hat nur den älteren `BearerTokenValidator` mit PSR-7-Anfragen). Eine Version für 6.5 bräuchte einen anderen Weg für das Codefeld auf der Login-Seite.

- **Zwischenversionen:** Getestet sind je Hauptversion eine frühe und die neueste Version. Versionen dazwischen sollten laufen, sind aber nicht einzeln geprüft.
- **Neue Shopware-Versionen:** `composer.json` erlaubt `~6.6.5 || ~6.7.0`. Shopware 6.8 lässt sich erst nach einer Freigabe installieren.
- **PHP:** getestet mit 8.2 und 8.3.
- **Datenbank:** getestet mit MySQL 8.0. Das Plugin nutzt nur einfache Tabellenbefehle.
- **Betrieb:** nur selbst gehostete Shops. In der Shopware-Cloud (SaaS) lassen sich keine Plugins installieren.
- **Authenticator-Apps:** Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden und jede andere App nach RFC 6238.
- **Andere Plugins:** Das Plugin braucht keinen Build der Administration und ändert keine Shopware-Tabelle.

## Inhalt

- [Kompatibilität](#kompatibilität)
- [Kurz erklärt](#kurz-erklärt)
- [Warum dieses Plugin](#warum-dieses-plugin)
- [So sieht es aus](#so-sieht-es-aus)
- [Ablauf](#ablauf)
- [Regeln für Codes und Sperre](#regeln-für-codes-und-sperre)
- [Was nicht betroffen ist](#was-nicht-betroffen-ist)
- [Voraussetzungen](#voraussetzungen)
- [Installation](#installation)
- [Authenticator-App einrichten](#authenticator-app-einrichten)
- [Notschalter](#notschalter)
- [Sperre aufheben](#sperre-aufheben)
- [Update und Deinstallation](#update-und-deinstallation)
- [Fragen und Antworten](#fragen-und-antworten)
- [Fehlersuche](#fehlersuche)
- [Technik](#technik)
- [Gespeicherte Daten](#gespeicherte-daten)
- [Protokoll](#protokoll)
- [Sicherheit](#sicherheit)
- [Tests](#tests)
- [Was noch besser werden kann](#was-noch-besser-werden-kann)
- [Änderungen](#änderungen)
- [Aufbau](#aufbau)

## Kurz erklärt

1. **Installieren, fertig.** Ab dann braucht jeder Admin-Benutzer nach dem Passwort einen Code. Ohne weitere Einrichtung kommt der Code per Mail.
2. **App ist sicherer als Mail.** Jeder Benutzer richtet seine Authenticator-App selbst im Profil ein: QR-Code scannen, Code eingeben, fertig. Dann gilt nur noch die App.
3. **Kein Weg vorbei.** Das Plugin sitzt an der Passwortprüfung von Shopware. Es greift bei jedem Passwort-Login, auch bei „Passwort bestätigen“ von außen.

## Warum dieses Plugin

Shopware schützt das Backend nur mit Benutzername und Passwort. Wer das Passwort hat, zum Beispiel aus einem Datenleck oder einem Phishing-Angriff, ist Administrator.

Andere 2FA-Plugins prüfen den Code nur beim normalen Login. Shopware kennt aber eine zweite Anmeldung mit `scope=user-verified` („Passwort bestätigen“). Diese lassen solche Plugins ohne Code durch. Ein `user-verified`-Token ist ein volles Admin-Token: Damit kann man Benutzer lesen und Integrationen anlegen. Mit nur dem Passwort kommt man also am zweiten Faktor vorbei.

Dieses Plugin sitzt deshalb direkt an der Passwortprüfung von Shopware. Es greift bei jedem Passwort-Login, auch bei `user-verified`.

## So sieht es aus

Die Bilder stammen aus Shopware 6.7.16.2. In 6.6 sieht die Login-Seite anders aus, das Codefeld arbeitet gleich ([Bild aus 6.6](docs/screenshots/10-code-mail-sw66.png)).

**1. Anmeldung wie immer: Benutzername und Passwort.**

![Login](docs/screenshots/01-login.png)

**2. Stimmt das Passwort, fragt die Seite nach dem Code.** Ohne App schickt der Shop den Code per Mail.

![Codefeld, Code per Mail](docs/screenshots/02-code-mail.png)

**3. Die Mail nennt den Shop, den Code und die IP-Adresse der Anmeldung.** Das Bild zeigt die Mail mit Beispielwerten für Shop und IP.

![Mail mit Code](docs/screenshots/09-mail.png)

**4. Mit eingerichteter App fragt die Seite nach dem Code aus der App.** Es geht keine Mail raus.

![Codefeld, Code aus der App](docs/screenshots/06-code-app.png)

**5. Falscher Code: Meldung direkt im Formular.** Der Benutzer kann es sofort noch einmal versuchen.

![Falscher Code](docs/screenshots/03-code-falsch.png)

**6. Nach 5 falschen Codes ist die Anmeldung gesperrt: beim ersten Mal 15 Minuten, bei Wiederholung länger.** Das Bild zeigt den Meldungstext bis 0.4.1.

![Gesperrt](docs/screenshots/07-gesperrt.png)

**7. „Passwort bestätigen“ im Backend braucht keinen neuen Code.** Der Benutzer ist ja schon angemeldet.

![Passwort bestätigen](docs/screenshots/08-passwort-bestaetigen.png)

**8. Die App richtet jeder Benutzer selbst ein: im Profil, unter dem Passwort.**

![Profil ohne App](docs/screenshots/11-profil-mail.png)

**9. QR-Code scannen, Code aus der App und Passwort eingeben.**

![Einrichtung mit QR-Code](docs/screenshots/12-profil-qr.png)

**10. Fertig. Ab der nächsten Anmeldung gilt der Code aus der App.**

![App ist eingerichtet](docs/screenshots/13-profil-app.png)

## Ablauf

```mermaid
flowchart TD
    A[Benutzername + Passwort] --> B{Passwort richtig?}
    B -- nein --> X[Fehler von Shopware<br>kein Code, keine Mail]
    B -- ja --> N{Notschalter an?}
    N -- ja --> OK[Angemeldet<br>Warnung im Log]
    N -- nein --> S{Passwort bestätigen<br>mit eigener Sitzung?}
    S -- ja --> OK2[Bestätigt, kein Code nötig]
    S -- nein --> L{Gesperrt?}
    L -- ja --> G[Abgelehnt<br>warten, bis die Sperre endet]
    L -- nein --> T{App eingerichtet?}
    T -- ja --> C1[Code aus der App]
    T -- nein --> M[Code per Mail]
    C1 --> P{Code richtig?}
    M --> P
    P -- ja --> OK3[Angemeldet]
    P -- nein --> F[Fehlversuch zählt<br>beim 5. kommt die Sperre]
```

## Regeln für Codes und Sperre

| | App-Code | Mail-Code |
|---|---|---|
| Gültig | 30 Sekunden, ±1 Schritt Uhrabweichung | 10 Minuten |
| Mehrfach nutzbar | nein, jeder Code gilt einmal | nein, jeder Code gilt einmal |
| Neuer Code | alle 30 Sekunden in der App | frühestens 60 Sekunden nach dem letzten; vorher bleibt der alte gültig |
| Gespeichert | Schlüssel der App | nur ein Hash des Codes |

**Sperre:** Nach 5 Fehlversuchen ist der Benutzer gesperrt. Fehlversuche sind falsche Codes (App und Mail) und falsche Passwörter in der Karte im Profil, alles in einem Zähler. Ein neuer Mail-Code setzt ihn nicht zurück, ein richtiges Passwort im Profil auch nicht, nur eine erfolgreiche Anmeldung. Während der Sperre gibt es keine Mail und keine Prüfung, auch nicht mit dem richtigen Code, und die Karte im Profil nimmt keine Änderung an.

**Die Sperre wächst.** Die erste Sperre dauert 15 Minuten. Jede weitere Sperre ohne erfolgreiche Anmeldung dazwischen dauert doppelt so lang, höchstens 24 Stunden:

| Sperre | 1. | 2. | 3. | 4. | 5. | 6. | 7. | ab der 8. |
|---|---|---|---|---|---|---|---|---|
| Dauer | 15 min | 30 min | 1 h | 2 h | 4 h | 8 h | 16 h | 24 h |

Eine erfolgreiche Anmeldung setzt die Stufe zurück. Jede Sperre endet von selbst.

**Mail bei Sperre.** Bei jeder Sperre bekommt der Benutzer eine Mail mit der Dauer und dem Hinweis, das Passwort zu ändern. Wer falsche Codes schickt, kennt ja schon das Passwort. Das gilt auch für Benutzer mit App.

Ein falsches Passwort zählt hier nicht mit. Dafür ist weiter Shopware zuständig.

## Was nicht betroffen ist

- **Integrationen** (`client_credentials`, z. B. ERP, Warenwirtschaft, Apps): melden sich weiter ohne Code an.
- **Laufende Sitzungen** (Refresh-Token): Wer beim Installieren schon angemeldet ist, bleibt angemeldet, bis die Sitzung abläuft. Wer alle sofort abmelden will, leert danach die Tabelle `refresh_token`.
- **Kundenkonten im Shop** (Storefront): nicht betroffen, das Plugin gilt nur für Admin-Benutzer.
- **Anmeldung über SSO** (Shopware 6.7, nur wo eingerichtet): läuft nicht über das Passwort und bekommt keinen Code von diesem Plugin.

## Voraussetzungen

- Jeder Admin-Benutzer hat eine Mailadresse, die er auch liest. Ohne erreichbare Mailadresse und ohne App kann er sich nicht mehr anmelden.
- Der Shop verschickt Mails (Mailer in den Systemeinstellungen) und hat eine Absenderadresse (Stammdaten oder Mailer). Kann der Shop die Mail nicht senden, lehnt er die Anmeldung ab. So kommt niemand ohne Code durch.
- Der Mailversand ist nicht abgeschaltet („E-Mail-Versand deaktivieren“ oder Staging-Modus). Sonst lehnt der Shop die Anmeldung ohne App mit einer klaren Meldung ab.
- Die Uhr des Servers stimmt (NTP). App-Codes hängen an der Uhrzeit.
- Serverzugang (SSH) für Installation und Notschalter. Die App-Einrichtung braucht keinen Serverzugang.

## Installation

Ordner nach `custom/plugins/NfxAdminTwoFactor` bringen, zum Beispiel:

```bash
git clone https://github.com/nfxmedia/NfxAdminTwoFactor.git custom/plugins/NfxAdminTwoFactor
```

Dann:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate NfxAdminTwoFactor
bin/console cache:clear
```

Ab jetzt braucht jeder Admin-Benutzer einen Code. Solange keine App eingerichtet ist, kommt er per Mail.

**Vor Live prüfen** (auf einer Stage, mit einem eigenen Admin-Benutzer):

1. In einem privaten Browserfenster anmelden. Das Feld „Bestätigungscode“ erscheint.
2. Die Mail kommt an. Sonst zuerst den Mailversand reparieren.
3. Der Code aus der Mail meldet an.
4. Den Notschalter einmal an- und wieder ausschalten, damit der Weg im Ernstfall bekannt ist.

Hinweis für macOS: `tar` legt `._*`-Dateien an, die die Migration brechen. Beim Packen `COPYFILE_DISABLE=1` setzen oder die Dateien auf dem Server löschen.

## Authenticator-App einrichten

Passende Apps: Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden und jede andere App nach RFC 6238.

### Im Backend (der normale Weg)

Jeder Benutzer richtet seine eigene App ein. Serverzugang ist nicht nötig.

1. Im Backend anmelden und das eigene Profil öffnen (Benutzermenü, dann „Dein Profil“).
2. Unter dem Passwort steht die Karte **Zweiter Faktor für die Anmeldung**. Dort **App einrichten** wählen.
3. Den QR-Code mit der App scannen. Ohne Kamera: den Schlüssel unter dem QR-Code von Hand in die App eingeben.
4. Den 6-stelligen Code aus der App und das eigene Passwort eingeben, dann **App aktivieren**.

![Einrichtung mit QR-Code](docs/screenshots/12-profil-qr.png)

- Erst **App aktivieren** speichert den Schlüssel. Wer vorher abbricht, behält den Code per Mail.
- Der Code beweist, dass die App richtig eingerichtet ist. So sperrt sich niemand durch einen Scanfehler aus.
- Das Passwort ist Pflicht. Eine offene Sitzung an einem fremden Rechner reicht nicht, um den zweiten Faktor umzustellen.
- Der QR-Code entsteht im Shop selbst. Der Schlüssel geht an keinen fremden Dienst.
- Ab der nächsten Anmeldung bekommt der Benutzer keine Mail-Codes mehr, nur noch die App gilt.

**App entfernen oder wechseln** (z. B. neues Handy): In derselben Karte das Passwort eingeben und **App entfernen** wählen. Danach kommt der Code wieder per Mail. Für das neue Handy die App neu einrichten.

### Per Konsole (für den Betreiber)

Für den Fall „Handy weg, Benutzer kommt nicht mehr ins Backend“:

```bash
bin/console nfx:2fa:totp <benutzername> --remove
```

Danach meldet sich der Benutzer mit Code per Mail an und richtet die App im Profil neu ein.

Der Befehl kann die App auch einrichten:

```bash
bin/console nfx:2fa:totp <benutzername> --issuer "Mein Shop"
```

Er gibt einen `otpauth://`-Link aus und speichert den Schlüssel sofort, ohne Probe-Code. Der Link ist der Schlüssel: nicht per Mail oder Chat weitergeben und in keinen QR-Dienst im Internet kopieren. Der Weg über das Profil ist sicherer.

## Notschalter

Für den Fall, dass niemand mehr ins Backend kommt, zum Beispiel weil der Mailversand ausfällt.

In die `.env.local` des Shops schreiben:

```
NFX_2FA_DISABLED=1
```

Dann gilt wieder die normale Anmeldung ohne Code. Das wirkt sofort, ohne `cache:clear`. Das Protokoll vermerkt jede solche Anmeldung als Warnung. Nach dem Problem die Zeile wieder entfernen.

Wenn der Shop eine kompilierte `.env.local.php` nutzt (`composer dump-env`), gehört der Wert dort hinein.

Der Notschalter braucht Serverzugang. Über das Backend oder die API lässt er sich nicht setzen.

## Sperre aufheben

Jede Sperre endet von selbst: die erste nach 15 Minuten, wiederholte Sperren später, höchstens nach 24 Stunden. Wer nicht warten kann, hebt sie auf dem Server auf:

```bash
bin/console nfx:2fa:totp <benutzername> --unlock
```

Der Befehl setzt auch die Stufe der Sperre zurück. Dasselbe in der Datenbank:

```sql
UPDATE nfx_admin_two_factor t JOIN user u ON u.id = t.user_id
SET t.locked_until = NULL, t.failed_attempts = 0, t.lock_count = 0
WHERE u.username = 'benutzername';
```

Eine Sperre ohne eigenes Zutun ist ein Warnzeichen: Jemand kennt das Passwort dieses Benutzers. Dann das Passwort ändern.

## Update und Deinstallation

Update: neue Version nach `custom/plugins/NfxAdminTwoFactor` kopieren, dann

```bash
bin/console plugin:refresh
bin/console plugin:update NfxAdminTwoFactor
bin/console cache:clear
```

Das Update von 0.2.0 auf 0.3.0 ergänzt zwei Spalten in der Tabelle. Eingerichtete Apps bleiben erhalten.

Deinstallation:

```bash
# Daten behalten (eingerichtete Apps sind nach einer neuen Installation noch da)
bin/console plugin:uninstall NfxAdminTwoFactor --keep-user-data

# Alles löschen, auch die Tabelle nfx_admin_two_factor
bin/console plugin:uninstall NfxAdminTwoFactor

bin/console cache:clear
```

Danach gilt wieder die normale Anmeldung ohne Code.

## Fragen und Antworten

**Gilt das für alle Admin-Benutzer?**
Ja. Es gibt keine Ausnahmen je Benutzer oder Rolle.

**Muss ich nach der Installation etwas einrichten?**
Nein. Der Code kommt per Mail an die Adresse des Admin-Benutzers. Die App ist freiwillig, aber sicherer.

**Kann ein Benutzer die App selbst einrichten?**
Ja. Im eigenen Profil, unter dem Passwort, mit QR-Code. Siehe [Authenticator-App einrichten](#authenticator-app-einrichten).

**Kann ein Admin die App eines anderen Benutzers einrichten oder entfernen?**
Im Backend nicht. Jeder ändert nur sich selbst und braucht dafür sein Passwort. Der Betreiber kann die App per Konsole entfernen.

**Handy verloren. Was nun?**
Jemand mit Serverzugang führt `bin/console nfx:2fa:totp <benutzername> --remove` aus. Dann kommt der Code wieder per Mail.

**Neues Handy, das alte ist noch da.**
Im Profil die App entfernen und mit dem neuen Handy neu einrichten.

**Die Mail kommt nicht an.**
Spam-Ordner prüfen. Dann den Mailversand des Shops prüfen und ins Protokoll schauen (siehe [Fehlersuche](#fehlersuche)). Bis das läuft, hilft der [Notschalter](#notschalter).

**Ich bin gesperrt.**
Die Dauer steht in der Mail, die du bei der Sperre bekommst. Warten oder die [Sperre aufheben](#sperre-aufheben) lassen.

**Ich habe eine Mail „Anmeldung gesperrt“ bekommen, war es aber nicht.**
Dann kennt jemand dein Passwort. Ändere es über „Passwort vergessen“ auf der Login-Seite und informiere den Shop-Betreiber.

**Warum kommt beim zweiten Versuch keine neue Mail?**
Der Shop schickt frühestens nach 60 Sekunden einen neuen Code. Bis dahin gilt der Code aus der letzten Mail.

**Mehrere Personen teilen sich einen Admin-Benutzer.**
Besser jeder Person einen eigenen Benutzer geben. Sonst: Der Mail-Code geht an eine Adresse. Den App-Schlüssel kann man auf mehreren Handys einrichten.

**Mein Skript meldet sich mit Benutzer und Passwort an der API an.**
Es braucht jetzt einen Code und läuft so nicht mehr unbeaufsichtigt. Auf eine Integration umstellen (Einstellungen → System → Integrationen). Integrationen brauchen keinen Code.

**Braucht „Passwort bestätigen“ im Backend einen Code?**
Nein, wenn der Benutzer angemeldet ist. Ja, wenn die Anfrage von außen ohne Sitzung kommt.

**Geht „Passwort vergessen“ noch?**
Ja, wie bisher per Mail. Nach dem neuen Passwort ist weiter ein Code nötig.

**In welcher Sprache sind Codefeld und Mail?**
Deutsch. Andere Sprachen gibt es noch nicht.

**Läuft das mit mehreren App-Servern?**
Ja. Codes, Zähler und Sperre liegen in der Datenbank.

**Was passiert mit Benutzern, die schon angemeldet sind?**
Sie bleiben angemeldet, bis ihre Sitzung abläuft (siehe [Was nicht betroffen ist](#was-nicht-betroffen-ist)).

**Bremst das Plugin den Shop?**
Nein. Es arbeitet nur bei der Anmeldung im Backend.

## Fehlersuche

| Zeichen | Ursache | Lösung |
|---|---|---|
| Meldung „Der Code konnte nicht per Mail verschickt werden“ | Mailversand des Shops scheitert, oder keine Absenderadresse | Mailer in den Systemeinstellungen prüfen, Grund im Log (`nfx 2FA: Mail-Code nicht versendet`). Bis dahin Notschalter. |
| Meldung „Der Mailversand des Shops ist abgeschaltet“ | „E-Mail-Versand deaktivieren“ in den Mailer-Einstellungen oder Staging-Modus | Einstellung prüfen. Bis dahin Notschalter. |
| Codefeld erscheint, aber keine Mail | Mail im Spam oder falsche Adresse am Benutzer | Adresse prüfen. |
| Codefeld erscheint nicht, Login geht ohne Code | Notschalter gesetzt oder Plugin nicht aktiv | `.env.local` prüfen, `bin/console plugin:list` |
| Codefeld erscheint nicht, Login scheitert mit allgemeinem Fehler | Alter Stand der Login-Seite im Cache | `bin/console cache:clear`, Browser neu laden |
| App-Code immer falsch | Uhr von Server oder Handy geht falsch, oder Schlüssel wurde neu erzeugt | Uhrzeit prüfen, App neu einrichten |
| Karte „Zweiter Faktor“ fehlt im Profil | Alter Stand der Administration im Cache | `bin/console cache:clear`, Browser neu laden |
| „Der Code passt nicht“ bei der Einrichtung | Uhr von Server oder Handy geht falsch, oder der Code ist schon abgelaufen | Uhrzeit prüfen, den aktuellen Code nehmen |
| „Zu viele Fehlversuche“ | 5 falsche Codes oder falsche Passwörter im Profil | Warten (15 Minuten, bei Wiederholung länger) oder [Sperre aufheben](#sperre-aufheben) |
| Migration bricht beim Installieren | `._*`-Dateien von macOS im Plugin-Ordner | Dateien löschen, neu installieren |

Alle Meldungen des Plugins im Log finden:

```bash
grep "nfx 2FA" var/log/*.log | tail -20
```

## Technik

Das Plugin dekoriert den Dienst `Shopware\Core\Framework\Api\OAuth\UserRepository`. Shopware fragt diesen Dienst bei jedem Login mit `grant_type=password` nach dem Benutzer.

1. Erst prüft Shopware Benutzer und Passwort wie immer. Ist das Passwort falsch, endet der Vorgang dort.
2. Bei anderen Anmeldearten (`client_credentials`, `refresh_token`) tut das Plugin nichts.
3. Bei `scope=user-verified` mit gültigem Zugriffstoken desselben Benutzers lässt es ohne Code durch („Passwort bestätigen“).
4. Ist der Benutzer gesperrt, lehnt es ab.
5. Sonst liest es den Code aus dem Feld `nfx_otp` der Anfrage an `/api/oauth/token`.
   - App eingerichtet: Prüfung gegen die App.
   - Keine App und kein Code: neuer Mail-Code, Antwort „Code nötig“.
   - Keine App, Code da: Prüfung gegen den Mail-Code.

Zwei Einzelheiten, die für die Sicherheit zählen:

- **Zählen vor dem Prüfen.** Jeder Versuch erhöht den Zähler in einem einzigen `UPDATE`, bevor der Code geprüft wird. Viele gleichzeitige Anfragen kommen so nicht über 5 Versuche. Dasselbe `UPDATE` setzt beim 5. Versuch die Sperrzeit. Bricht eine Anfrage danach ab, endet die Sperre trotzdem nach 15 Minuten.
- **Einlösen in einem Schritt.** Ein Code wird mit einem `UPDATE` samt Bedingung verbraucht. Von zwei gleichzeitigen Anfragen mit demselben Code kommt nur eine durch.

- **Mail direkt über den Mailer.** Die Mail mit dem Code geht über den Mailer von Symfony, mit derselben Versandart wie in den Mailer-Einstellungen. Sie geht bewusst nicht über den `MailService` von Shopware: Der schreibt Mailinhalt und Vorlagendaten ins Ereignisprotokoll (`log_entry`, `var/log`), Plugins wie ein Mail-Archiv speichern die Mail, und die BCC-Adresse aus den Einstellungen bekommt eine Kopie. So landet der Code nur beim Benutzer. Die Texte stehen im Plugin; Werte wie der Vorname werden eingesetzt und in der HTML-Mail maskiert.

Shopware 6.7 fragt den Benutzer je Anfrage zweimal ab. Das Plugin merkt sich deshalb für die laufende Anfrage, dass der Code schon geprüft ist.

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

Die Kennung steht im Feld `detail` des Fehlers.

| HTTP | Kennung | Bedeutung |
|---|---|---|
| 400 | Shopware-Standard | Benutzername oder Passwort falsch |
| 401 | `nfx-otp-totp` | Passwort richtig, App-Code fehlt |
| 401 | `nfx-otp-mail` | Passwort richtig, Mail-Code verschickt (oder letzter Code jünger als 60 Sekunden) |
| 401 | `nfx-otp-wrong-totp` | App-Code falsch oder schon benutzt |
| 401 | `nfx-otp-wrong-mail` | Mail-Code falsch |
| 401 | `nfx-otp-wrong-mail-expired` | kein gültiger Mail-Code (abgelaufen oder schon benutzt) |
| 401 | `nfx-otp-wrong-mail-failed` | Mail konnte nicht verschickt werden |
| 401 | `nfx-otp-wrong-mail-disabled` | Mailversand im Shop abgeschaltet („E-Mail-Versand deaktivieren“ oder Staging-Modus) |
| 401 | `nfx-otp-wrong-no-mail` | Benutzer hat keine Mailadresse |
| 401 | `nfx-otp-wrong-locked` | zu viele Fehlversuche, gesperrt (15 Minuten, bei Wiederholung länger) |
| 200 | – | angemeldet |

### Einrichtung im Profil

Vier Routen der Admin-API, alle nur für den angemeldeten Benutzer selbst. Integrationen bekommen 403.

| Route | Zweck |
|---|---|
| `GET /api/_action/nfx-2fa/status` | Ist eine App eingerichtet? |
| `POST /api/_action/nfx-2fa/setup` | Neuer Schlüssel und QR-Code als SVG. Gespeichert wird noch nichts. |
| `POST /api/_action/nfx-2fa/confirm` | Speichert den Schlüssel. Braucht `secret`, einen passenden `code` und das `password`. |
| `POST /api/_action/nfx-2fa/remove` | Entfernt die App. Braucht das `password`. |

- Ein falsches Passwort zählt als Fehlversuch (Antwort 400 `password`). Beim 5. Fehlversuch und während der Sperre kommt 429 `locked`.
- Der Code der Einrichtung gilt nicht noch einmal für eine Anmeldung.
- Den QR-Code baut `src/Auth/QrCode.php` selbst (ISO 18004, Byte-Modus, Fehlerkorrektur M, Größen 1 bis 10). Es gibt keine fremde Bibliothek und keinen fremden Dienst.
- Die Karte im Profil ist eine Erweiterung der Komponente `sw-profile-index-general`. Sie liegt im selben Seiten-Template wie das Codefeld.

### Codefeld auf der Login-Seite

Auf der Login-Seite lädt Shopware keine Plugin-Skripte. Das Plugin erweitert deshalb das Seiten-Template der Administration (`administration_login_scripts`) und überschreibt dort die Komponente `sw-login-login`.

- Shopware 6.7: Registrierung über `window._swLoginOverrides`.
- Shopware 6.6: Registrierung direkt nach dem Laden der Administration.
- Für „Passwort bestätigen“ schickt die Seite das eigene Zugriffstoken mit. Daran erkennt das Plugin die eigene Sitzung.
- Fehlermeldungen stehen im Formular selbst. Das hängt nicht von Bausteinen ab, die sich zwischen Shopware-Versionen ändern.

## Gespeicherte Daten

Eigene Tabelle `nfx_admin_two_factor`, eine Zeile je Benutzer:

| Spalte | Inhalt |
|---|---|
| `user_id` | Admin-Benutzer; wird ein Benutzer gelöscht, löscht die Datenbank die Zeile mit |
| `totp_secret` | Schlüssel der Authenticator-App (leer ohne App) |
| `totp_last_step` | zuletzt benutzter App-Code, damit er kein zweites Mal gilt |
| `mail_code_hash` | Hash des aktuellen Mail-Codes, nach erfolgreicher Anmeldung gelöscht |
| `mail_code_expires` | Ablaufzeit des Mail-Codes (UTC) |
| `failed_attempts` | Fehlversuche (falsche Codes, falsche Passwörter im Profil) seit der letzten erfolgreichen Anmeldung |
| `locked_until` | Ende der Sperre (UTC), leer ohne Sperre |
| `lock_count` | Sperren seit der letzten erfolgreichen Anmeldung; bestimmt die Dauer der nächsten Sperre |
| `lock_notified` | Sperre, zu der die Mail an den Benutzer schon verschickt ist |
| `mail_code_attempts` | aus 0.2.0, nicht mehr benutzt |

Die Daten liegen bewusst nicht in Custom Fields. Custom Fields kann jeder Admin über die API lesen, diese Tabelle nicht.

## Protokoll

Das Plugin schreibt ins normale Shopware-Log (`var/log/`), Zeilen beginnen mit `nfx 2FA:`.

- Info: Anmeldung mit App-Code, Anmeldung mit Mail-Code, Mail-Code verschickt, App eingerichtet.
- Warnung: falscher App-Code, falscher Mail-Code, Benutzer gesperrt, Anmeldung mit aktivem Notschalter, App entfernt, falsches Passwort in der Profilkarte.
- Fehler: Mail nicht verschickt, Mailversand abgeschaltet, Benutzer ohne Mailadresse, Mail zur Sperre nicht verschickt.

Codes und Passwörter stehen nie im Log, nur der Benutzername. Seit 0.4.1 steht der Mail-Code auch nicht mehr im Ereignisprotokoll von Shopware oder in einem Mail-Archiv (siehe [Technik](#technik)).

Beispiel:

```
app.INFO: nfx 2FA: Mail-Code verschickt {"user":"admin"}
app.WARNING: nfx 2FA: falscher Mail-Code {"user":"admin"}
app.WARNING: nfx 2FA: zu viele Fehlversuche, Benutzer vorübergehend gesperrt {"user":"admin"}
```

## Sicherheit

### Wovor das Plugin schützt

Der Angreifer kennt Benutzername und Passwort eines Admin-Benutzers. Er hat keinen Zugriff auf das Postfach, das Handy oder den Server. Dann kommt er nicht ins Backend:

- Jeder Passwort-Login braucht einen Code, auch `user-verified` von außen.
- Raten hilft nicht: 5 Versuche, dann Sperre. Die Sperre wächst von 15 Minuten bis 24 Stunden. Auf Dauer bleiben 5 Versuche am Tag bei 1.000.000 möglichen Codes. Das gilt auch für das Passwort in der Profilkarte.
- Der Benutzer merkt den Angriff: Bei jeder Sperre bekommt er eine Mail.
- Ein mitgelesener Code lässt sich nicht noch einmal benutzen.

### Audit vom 09.12.2026

Geprüft: der ganze Code, alle Anmeldewege von Shopware 6.6 und 6.7, dazu Tests gegen vier Shopware-Versionen. Diese Punkte sind gefunden und in 0.3.0 behoben:

| # | Schwere | Fund in 0.2.0 | Stand 0.3.0 |
|---|---|---|---|
| 1 | hoch | Mit Shopware 6.7.16 scheiterte jede Anmeldung mit richtigem Code. Shopware fragt den Benutzer dort zweimal je Anfrage ab, der Code war beim zweiten Mal verbraucht. | behoben |
| 2 | hoch | Scheiterte der Mailversand, merkte das Plugin es nicht. Shopware fängt den Fehler selbst ab. Der Benutzer sah das Codefeld, bekam aber nie eine Mail. | behoben: Anmeldung wird abgelehnt, klare Meldung, kein Code bleibt gültig |
| 3 | mittel | Codes ließen sich unbegrenzt raten. App-Codes hatten keine Grenze. Beim Mail-Code setzte jeder neue Code den Zähler zurück. | behoben: gemeinsamer Zähler, Sperre nach 5 Fehlversuchen |
| 4 | mittel | Mit dem Passwort ließen sich beliebig viele Mails an den Benutzer auslösen. | behoben: neuer Code frühestens nach 60 Sekunden, keine Mail während der Sperre |
| 5 | niedrig | Zwei gleichzeitige Anfragen mit demselben Code kamen beide durch. | behoben: Einlösen in einem Schritt |
| 6 | niedrig | Der Shopname in der Mail kam aus dem Host-Header der Anfrage. Den kann ein Angreifer wählen. | behoben: Name aus `APP_URL` |
| 7 | niedrig | Nach einem falschen Code blieb die Login-Seite in neuen 6.7-Versionen im Ladezustand hängen. | behoben: Meldung im Formular |
| 8 | Hinweis | Die Deinstallation ließ die Tabelle immer stehen. | Shopware-Standard: bleibt nur mit `--keep-user-data` |

Ohne Fund geprüft: kein Weg an der Codepflicht vorbei über `user-verified`, fremde oder erfundene Tokens, Refresh-Token oder den Autorisierungs-Code-Weg von 6.7. Die Tabelle ist nicht über die API lesbar. Kein Code und kein Passwort im Log.

### Nachtrag vom 10.12.2026

| # | Schwere | Fund in 0.3.0 | Stand 0.4.0 |
|---|---|---|---|
| 9 | mittel | Shopware rendert Mailtexte als Twig-Vorlage. Vorname und Benutzername standen direkt im Text. Ein Benutzer konnte über seinen Vornamen Twig-Code in die Mail bringen. Das Audit vom 09.12. hatte nur die HTML-Maskierung geprüft und das übersehen. | behoben: Namen, Shop, Code und IP gehen als Daten in die Vorlage. Ein Test prüft das. |

Neu in 0.4.0 und mitgeprüft: die Einrichtung im Profil. Jeder Benutzer ändert nur sich selbst. Einrichten und Entfernen verlangen das Passwort. Integrationen und Anfragen ohne Anmeldung haben keinen Zugriff.

### Nachtrag vom 10.12.2026, Prüfung von 0.4.0 auf Shopware 6.7.11.1

| # | Schwere | Fund in 0.4.0 | Stand 0.4.1 |
|---|---|---|---|
| 10 | mittel | Der Mail-Code stand im Klartext im Ereignisprotokoll von Shopware (`log_entry`, über API und Administration für Admins lesbar) und in `var/log`: Shopware protokolliert Mails samt Vorlagendaten. Ein aktives Mail-Archiv (z. B. FroshPlatformMailArchive) speicherte die Mail, eine BCC-Adresse aus den Mailer-Einstellungen bekam eine Kopie. Die Aussage „kein Code im Log“ aus dem Audit vom 09.12. stimmte nicht. | behoben: Versand direkt über den Mailer, nicht über den `MailService` |
| 11 | hoch | `composer.json` erlaubte 6.6.0 bis 6.6.4. Dort fehlt der Block für das Codefeld (niemand kommt mehr ins Backend), in 6.6.0 auch der Dienst `SymfonyBearerTokenValidator` (Shop stoppt bei der Aktivierung). | behoben: `~6.6.5 \|\| ~6.7.0` |
| 12 | mittel | Das Passwort in der Profilkarte („App aktivieren“, „App entfernen“) ließ sich unbegrenzt raten, an der Bremse der Login-Seite vorbei. Mit einer gekaperten Sitzung wurde so aus einem befristeten Zugang ein dauerhafter. | behoben: Falsche Passwörter zählen in denselben Zähler wie falsche Codes |
| 13 | niedrig | Brach eine Anfrage zwischen Zählen und Sperren ab, blieb der Zähler bei 5 ohne Sperrzeit. Der Benutzer war dann dauerhaft gesperrt, auch mit dem richtigen Code. | behoben: Zählen und Sperren in einem `UPDATE`; ein solcher Altzustand löst sich beim nächsten Versuch |
| 14 | niedrig | Abgeschalteter Mailversand („E-Mail-Versand deaktivieren“, Staging-Modus) sah wie ein erfolgreicher Versand aus: Codefeld, aber nie eine Mail. | behoben: klare Meldung, Anmeldung abgelehnt |
| 15 | Hinweis | Die Profilkarte zeigte während des Ladens „Code kommt per Mail“ und „App einrichten“, auch bei eingerichteter App. | behoben: „Wird geladen …“, bei Fehler eine Meldung |

### Nachtrag vom 11.12.2026, Prüfung von 0.4.1

| # | Schwere | Fund in 0.4.1 | Stand 0.4.2 |
|---|---|---|---|
| 16 | mittel | Die Sperre dauerte immer 15 Minuten. Wer das Passwort kannte, hatte damit 480 Versuche am Tag, ohne Ende. Gerechnet ergibt das für einen Benutzer mit App (3 Codes gelten gleichzeitig) 4 % Trefferchance in 30 Tagen und 41 % in einem Jahr, mit Mail-Code 1,4 % und 16 %. Ein Benutzer mit App bekam davon nichts mit, es stand nur im Log. | behoben: Die Sperre wächst bis 24 Stunden, auf Dauer bleiben 5 Versuche am Tag (unter 1 % im Jahr). Der Benutzer bekommt bei jeder Sperre eine Mail. |
| 17 | Hinweis | `tests/api-test.sh` hatte zwei Fehler. Der Mailversand blieb auf Shopware 6.6 nach einem Testschritt abgeschaltet (23 Folgefehler), und ein Fall erwartete einen falschen Zählerstand. 0.4.1 war deshalb nicht mit dem Skript geprüft. | behoben, 85 von 85 Fällen auf vier Versionen |

Ohne Fund geprüft: Ungewöhnliche Werte im Codefeld (Liste, Objekt, `true`, `null`) umgehen nichts und zählen keinen Versuch. Der Mailer verschickt sofort, nicht über eine Warteschlange. Scheitert der Versand, schreibt Shopware die Mail samt Code ins Ereignisprotokoll; dieser Code ist dann aber schon ungültig. Die Rückgabe eines Versuchs im Profil lässt sich nicht nutzen, um eine Sperre aufzuheben.

### Grenzen, die bleiben

- **Plugin abschalten:** Jede Admin-Sitzung mit dem Recht für Erweiterungen kann das Plugin über Backend oder API abschalten, ohne „Passwort bestätigen“. Danach reicht für alle wieder das Passwort. Geprüft auf 6.7.16.2. Das ist Shopware-Standard und im Plugin nicht zu verhindern. Das Recht für Erweiterungen deshalb nur wenigen Rollen geben.

- **Mail als zweiter Faktor:** Wer das Postfach des Benutzers hat, bekommt den Code. Er kann über „Passwort vergessen“ auch das Passwort neu setzen. Für Benutzer ohne App ist das Postfach dann der einzige Schutz. Die App ist deshalb sicherer.
- **App-Schlüssel im Klartext:** `totp_secret` liegt lesbar in der Datenbank. Wer die Datenbank oder ein Backup lesen kann, kann App-Codes erzeugen.
- **Code im Betreff der Mail:** Bequem, aber auf einem gesperrten Handy in der Vorschau sichtbar.
- **Sperre als Störmittel:** Wer das Passwort kennt, kann den Benutzer immer wieder aussperren, mit wachsender Sperre bis zu 24 Stunden am Stück. Er kommt damit nicht hinein. Der Benutzer bekommt eine Mail und ändert das Passwort über „Passwort vergessen“; die laufende Sperre hebt dann der Betreiber mit `--unlock` auf. Dasselbe gilt für jemanden mit einer gekaperten Sitzung, der in der Profilkarte Passwörter rät.
- **Bestehende Sitzungen** bleiben nach der Installation gültig, bis sie ablaufen.
- **Keine Ersatzcodes:** Bei verlorenem Handy hilft nur jemand mit Serverzugang.
- **Benutzer ohne Passwort** (nur SSO): Die Einrichtung im Profil verlangt das Passwort und geht für sie nicht. Sie brauchen den Code aber auch nicht, siehe [Was nicht betroffen ist](#was-nicht-betroffen-ist).
- **Mailversand über die Warteschlange:** Shopware verschickt Mails im Standard sofort. Wer den Mailer von Symfony selbst auf die Warteschlange umstellt (`framework.mailer.message_bus`), dem fällt ein Versandfehler nicht mehr auf: Die Anmeldung wartet dann auf eine Mail, die nicht kommt.
- **Entwicklungsumgebung:** Mit `APP_ENV=dev` zeigt der Symfony-Profiler verschickte Mails samt Code. Im Livebetrieb (`prod`) gibt es den Profiler nicht.
- **Prototyp:** Getestet auf Testshops, noch nicht lange im Einsatz. Vor Live immer erst auf einer Stage prüfen.

Eine Sicherheitslücke gefunden? Bitte direkt an nfx melden, nicht als öffentliches Issue.

## Tests

Drei Prüfungen liegen im Ordner `tests/`:

| Datei | Prüft |
|---|---|
| `tests/totp-rfc6238.php` | die TOTP-Berechnung gegen die Testwerte aus RFC 6238 |
| `tests/qrcode.php` | den QR-Code gegen Prüfsummen von Codes, die ein unabhängiger Leser (OpenCV) richtig gelesen hat |
| `tests/api-test.sh` | 85 Fälle über die API gegen einen laufenden Testshop |

So läuft der Test gegen einen frischen Shop in Docker:

```bash
docker run -d --name nfx2fa-test -p 127.0.0.1:18672:80 \
  -v "$PWD":/var/www/html/custom/plugins/NfxAdminTwoFactor dockware/shopware:6.7.16.2
```

```bash
docker exec nfx2fa-test sh -c 'cd /var/www/html && bin/console plugin:refresh && bin/console plugin:install --activate NfxAdminTwoFactor && bin/console cache:clear'
```

```bash
tests/api-test.sh nfx2fa-test 18672
```

Das Skript nur gegen Testshops fahren. Es leert die Tabelle des Plugins und legt einen Benutzer an. Die Codes liest es aus dem Test-Postfach des Docker-Images.

**Mail-Code von Hand testen:** Seit 0.4.1 steht der Code in keinem Log mehr. Auf einem Testshop ohne echtes Postfach hilft ein Mail-Fänger wie [Mailpit](https://mailpit.axllent.org/): Mailer in den Einstellungen auf SMTP `localhost:1025` stellen, die Mails erscheinen unter http://localhost:8025.

### Ergebnis 0.4.2 vom 11.12.2026

| | 6.6.10.5 | 6.6.10.32 | 6.7.2.2 | 6.7.16.2 |
|---|---|---|---|---|
| API-Test, 85 Fälle | 85 ok | 85 ok | 85 ok | 85 ok |
| Update von 0.4.1 auf 0.4.2 (neue Spalten) | – | – | – | ok |

Im Browser ist 0.4.2 nicht geprüft. Geändert sind dort nur zwei Meldungstexte.

### Ergebnis 0.4.1 vom 10.12.2026

Geprüft auf Shopware 6.7.11.1 (PHP 8.3) mit eigenem SMTP-Empfänger, über API und im Browser:

- Mail kommt an (Absender, Empfänger, Betreff mit Code, HTML), Anmeldung mit dem Code.
- Der Code steht danach nicht in `var/log`, nicht in `log_entry` und nicht im Mail-Archiv (FroshPlatformMailArchive aktiv).
- Vorname mit Platzhalter bleibt wörtlich und ist in der HTML-Mail maskiert.
- Mailserver nicht erreichbar: Anmeldung abgelehnt, kein Code gespeichert. „E-Mail-Versand deaktivieren“: klare Meldung im Formular, keine Mail.
- Sperre beim 5. falschen Code, abgelaufene Sperre, 5. Versuch richtig, 12 gleichzeitige falsche Codes (höchstens 4 geprüft), Altzustand „Zähler 5 ohne Sperrzeit“.
- Profilkarte: falsche Passwörter zählen, richtige nicht, Sperre beim 5., auch die Anmeldung ist dann gesperrt. Meldung im Browser, „Wird geladen …“ bei langsamer Verbindung.

Auf Shopware 6.6.10.5 von Hand geprüft, mit echtem Postfach: Anmeldung mit Mail-Code, Anmeldung mit App-Code, Einrichtung in der Profilkarte.

Das erweiterte `tests/api-test.sh` (73 Fälle) lief für 0.4.1 erst am 11.12.2026, nach der Korrektur des Skripts: 73 von 73 auf 6.6.10.5 und 6.7.16.2.

### Ergebnis 0.4.0 vom 10.12.2026

| | 6.6.10.5 | 6.6.10.32 | 6.7.2.2 | 6.7.16.2 |
|---|---|---|---|---|
| API-Test, 65 Fälle | 65 ok | 65 ok | 65 ok | 65 ok |
| Update von 0.3.0 auf 0.4.0 | ok | ok | ok | ok |
| App im Profil einrichten, mit App anmelden, App entfernen (Browser) | ok | – | – | ok |
| QR-Code aus dem Bildschirmfoto zurückgelesen | – | – | – | ok |

Stand 09.12.2026 mit 0.3.0, seitdem im Browser nicht wiederholt:

| | 6.6.10.5 | 6.6.10.32 | 6.7.2.2 | 6.7.16.2 |
|---|---|---|---|---|
| Login im Browser mit Mail-Code | ok | ok | ok | ok |
| Login im Browser mit App-Code | ok | ok | ok | ok |
| Falscher Code und Sperre im Browser | ok | ok | ok | ok |
| „Passwort bestätigen“ im Backend | ok | ok | ok | ok |
| Update von 0.2.0 auf 0.3.0 | ok | ok | ok | ok |
| Neuinstallation und Deinstallation | ok | – | – | ok |

Der QR-Code ist zusätzlich in allen Größen 1 bis 10 und mit allen acht Masken erzeugt und mit OpenCV zurückgelesen worden (28 Codes, 28 richtig).

Die Fälle im Überblick (Stand 0.4.1):

| Bereich | Fälle |
|---|---|
| Code per Mail | falsches Passwort (keine Mail), Code nötig, keine zweite Mail unter 60 Sekunden, falscher Code, richtiger Code, Code nicht in `log_entry` und `var/log`, Code zweimal benutzt, `user-verified` ohne Code, falsches Passwort mit richtigem Code |
| Gleichzeitigkeit | derselbe Code in zwei gleichzeitigen Anfragen (genau eine kommt durch), 12 falsche Codes gleichzeitig (höchstens 5 werden geprüft) |
| Sperre | Sperre beim 5. Fehlversuch, richtiger Code während der Sperre, keine Mail während der Sperre, Anmeldung nach der Sperre, Zähler überlebt neuen Mail-Code, Zähler 5 ohne Sperrzeit |
| Mailversand kaputt oder abgeschaltet | Anmeldung abgelehnt, kein Code gespeichert, keine Mail |
| Authenticator-App | Einrichten per Befehl, Code nötig (keine Mail), falscher Code, richtiger Code, Code zweimal benutzt, älterer Code |
| Passwort bestätigen | mit eigener Sitzung, mit Sitzung eines anderen Benutzers, mit erfundenem Token, ohne Token, eigene Sitzung mit falschem Passwort, eigene Sitzung bei normalem Login |
| Einrichtung im Profil | Status, kein Zugriff ohne Anmeldung, kein Zugriff für Integrationen, Schlüssel und QR-Code, nichts gespeichert vor dem Aktivieren, falsches Passwort, falscher Code, zu kurzer Schlüssel, Aktivieren, Code der Einrichtung gilt nicht für die Anmeldung, anderer Benutzer sieht und ändert nur sich selbst, Entfernen, richtiges Passwort zählt nicht, 5. falsches Passwort sperrt auch die Anmeldung |
| Wachsende Sperre | 15, 30 und 60 Minuten, Obergrenze 24 Stunden, genau eine Mail je Sperre auch bei 8 gleichzeitigen Anfragen, Dauer in der Mail, `--unlock`, erfolgreiche Anmeldung setzt die Stufe zurück, richtiges Passwort im Profil beim 5. Versuch sperrt nicht |
| Mailtext | Vorname mit Twig-Code bleibt wörtlich, HTML ist maskiert |
| Rest | Integration ohne Code, Refresh-Token ohne Code, Notschalter an und aus, App entfernen, Tabelle nicht über die API lesbar |

## Was noch besser werden kann

Nach Nutzen geordnet. Nichts davon ist in 0.4.2 enthalten.

1. **Ersatzcodes:** Zehn Einmal-Codes für den Fall „Handy weg“.
2. **App-Schlüssel verschlüsselt speichern:** Dann reicht ein Datenbank-Backup allein nicht mehr für App-Codes.
3. **App zur Pflicht machen:** Je Benutzer oder Rolle festlegen, dass Mail nicht genügt.
4. **Englische Texte** für Codefeld, Profilkarte und Mail.

## Änderungen

### 0.4.2 (11.12.2026)

- Sicherheit: Die Sperre wächst. Erst 15 Minuten, dann bei jeder weiteren Sperre doppelt so lang, höchstens 24 Stunden. Eine erfolgreiche Anmeldung setzt das zurück. Vorher waren auf Dauer 480 Versuche am Tag möglich.
- Neu: Bei jeder Sperre bekommt der Benutzer eine Mail mit der Dauer und dem Hinweis, das Passwort zu ändern.
- Neu: `bin/console nfx:2fa:totp <benutzername> --unlock` hebt eine Sperre auf.
- Zwei neue Spalten in der Tabelle (`lock_count`, `lock_notified`). Das Update legt sie an, eingerichtete Apps bleiben erhalten.
- Tests: zwei Fehler im Skript behoben, 85 statt 73 Fälle.

### 0.4.1 (10.12.2026)

- Sicherheit: Die Mail mit dem Code geht direkt über den Mailer. Der Code steht nicht mehr im Ereignisprotokoll von Shopware (`log_entry`, `var/log`), nicht in einem Mail-Archiv und geht nicht an die BCC-Adresse aus den Einstellungen. Text und Aussehen der Mail bleiben gleich.
- Sicherheit: Falsche Passwörter in der Profilkarte zählen wie falsche Codes. Nach 5 Fehlversuchen sind Anmeldung und Profilkarte 15 Minuten gesperrt.
- Die Sperre endet immer nach 15 Minuten. Vorher konnte ein abgebrochener Versuch einen Benutzer dauerhaft sperren.
- Ist der Mailversand abgeschaltet („E-Mail-Versand deaktivieren“, Staging-Modus), lehnt der Shop die Anmeldung mit klarer Meldung ab, statt auf eine Mail warten zu lassen, die nie kommt.
- Shopware 6.6 erst ab 6.6.5 (`composer.json`): Ältere 6.6-Versionen haben keinen Platz für das Codefeld.
- Profilkarte: „Wird geladen …“, bis der Stand da ist, statt kurz „Code kommt per Mail“.
- Tests: 73 statt 65 Fälle.
- Keine Änderung an der Datenbank.

### 0.4.0 (10.12.2026)

- Neu: Jeder Benutzer richtet seine Authenticator-App im Profil ein, mit QR-Code. Die Konsole ist dafür nicht mehr nötig.
- Neu: App im Profil entfernen.
- Die Mail mit dem Code ist gestaltet: Shopname, großer Code, Gültigkeit, IP und ein klarer Warnhinweis.
- Sicherheit: Vorname und Benutzername gehen als Daten in die Mail-Vorlage. Vorher konnte ein Benutzer über seinen Vornamen Twig-Code in die Mail bringen.
- Tests: 65 statt 45 Fälle, dazu eine Prüfung für den QR-Code.
- Keine Änderung an der Datenbank. Eingerichtete Apps bleiben erhalten.

### 0.3.0 (09.12.2026)

- Läuft jetzt mit Shopware 6.7.16. Mit 0.2.0 scheiterte dort jede Anmeldung.
- Sperre: 15 Minuten nach 5 falschen Codes, für App und Mail gemeinsam.
- Scheitert der Mailversand, lehnt der Shop die Anmeldung mit klarer Meldung ab.
- Neuer Mail-Code frühestens nach 60 Sekunden.
- Ein Code lässt sich auch mit gleichzeitigen Anfragen nur einmal einlösen.
- Shopname in der Mail aus `APP_URL` statt aus dem Host-Header.
- Fehlermeldungen stehen im Formular. Nach falschem Code bleibt die Seite nicht mehr im Ladezustand.
- Deinstallation ohne `--keep-user-data` löscht die Tabelle.
- Neu: Tests in `tests/`.

### 0.2.0 (13.11.2026)

- Erster Stand: Code aus der App oder per Mail, Notschalter, Befehl `nfx:2fa:totp`.

## Aufbau

| Datei | Aufgabe |
|---|---|
| `src/NfxAdminTwoFactor.php` | Plugin-Klasse, räumt bei der Deinstallation auf |
| `src/Auth/SecondFactorUserRepository.php` | Decorator auf den OAuth-`UserRepository`: prüft App- oder Mail-Code, verschickt die Mail |
| `src/Auth/AttemptLimiter.php` | Zähler für Fehlversuche, wachsende Sperre und Mail bei Sperre, gemeinsam für Anmeldung und Profilkarte |
| `src/Auth/Totp.php` | TOTP nach RFC 6238 (SHA1, 30 Sekunden, 6 Stellen) ohne Fremdbibliothek |
| `src/Auth/QrCode.php` | QR-Code als SVG ohne Fremdbibliothek |
| `src/Controller/TwoFactorController.php` | Routen für die Einrichtung im Profil |
| `src/Command/TotpCommand.php` | Konsolenbefehl `nfx:2fa:totp` für den Betreiber: App entfernen oder einrichten |
| `src/Migration/Migration1763030000AdminTwoFactor.php` | legt die Tabelle `nfx_admin_two_factor` an |
| `src/Migration/Migration1765300000LoginLock.php` | ergänzt Zähler und Sperre |
| `src/Migration/Migration1765410000LockEscalation.php` | ergänzt Sperrstufe und Merker für die Mail bei Sperre |
| `src/Resources/config/services.xml` | registriert Decorator, Controller und Befehl |
| `src/Resources/config/routes.xml` | lädt die Routen des Controllers |
| `src/Resources/views/administration/index.html.twig` | Codefeld auf der Login-Seite und Karte im Profil |
| `tests/` | TOTP-Prüfung, QR-Prüfung und API-Test |
| `docs/screenshots/` | Bilder für diese Datei |

---

<p align="center">
  <a href="#nfxadmintwofactor">Nach oben</a> ·
  <a href="#installation">Installation</a> ·
  <a href="#fragen-und-antworten">Fragen und Antworten</a> ·
  <a href="#änderungen">Änderungen</a> ·
  <a href="https://github.com/nfxmedia/NfxAdminTwoFactor/issues">Fehler melden</a>
</p>

<p align="center">
  <b>Fehler gefunden oder eine Idee?</b> Ein <a href="https://github.com/nfxmedia/NfxAdminTwoFactor/issues">Issue</a> hilft. Sicherheitslücken bitte nicht öffentlich, sondern direkt an nfx melden.<br>
  Hilft dir das Plugin? Dann freut uns ein Stern auf GitHub.
</p>

<p align="center">
  Gebaut von <a href="https://github.com/nfxmedia">nfxmedia</a> · © 2026 nfxmedia · Lizenz laut <code>composer.json</code>: proprietär<br>
  Shopware ist eine Marke der shopware AG. Dieses Plugin ist kein Produkt der shopware AG.
</p>
