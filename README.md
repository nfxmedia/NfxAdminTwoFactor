# NfxAdminTwoFactor

Zweiter Faktor für die Shopware-Administration. Nach dem richtigen Passwort verlangt der Shop einen 6-stelligen Code: aus einer Authenticator-App oder per Mail.

Läuft auf Shopware 6.6 und 6.7 (getestet mit 6.6.10.5 und 6.7.2.2). Status: Prototyp.

## Wie es funktioniert

1. Shopware prüft wie immer Benutzer und Passwort. Bei falschem Passwort kommt die normale Fehlermeldung, kein Code und keine Mail.
2. Stimmt das Passwort, verlangt der Shop einen Code:
   - **Authenticator-App** (Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden …), wenn sie für den Benutzer eingerichtet ist. RFC 6238, 30 Sekunden, ±1 Schritt Uhrabweichung. Jeder Code gilt nur einmal.
   - **Sonst Code per Mail** an die Adresse des Admin-Benutzers (Mailversand des Shops). Der Code gilt 10 Minuten und verfällt nach 5 falschen Versuchen. Der Shop speichert nur einen Hash.
3. Die Login-Seite zeigt dafür ein Codefeld. Das Feld kommt aus einem Plugin-Template, ein Administration-Build ist nicht nötig.
4. „Passwort bestätigen“ im Backend (z. B. beim Bearbeiten eines Benutzers) braucht keinen neuen Code. Das gilt nur mit einer gültigen Sitzung desselben Benutzers.

Nicht betroffen sind Integrationen (`client_credentials`) und laufende Sitzungen (Refresh-Token).

### Warum an der Passwortprüfung

Andere 2FA-Plugins prüfen den Code nur beim normalen Login und lassen `scope=user-verified` durch. Ein solches Token ist ein volles Admin-Token: Damit kann man Benutzer lesen und Integrationen anlegen. Mit nur dem Passwort käme man also am zweiten Faktor vorbei.

Dieses Plugin dekoriert `Shopware\Core\Framework\Api\OAuth\UserRepository` und greift deshalb bei jedem Passwort-Login, auch bei `user-verified`.

## Installation

Ordner nach `custom/plugins/NfxAdminTwoFactor` kopieren, dann:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate NfxAdminTwoFactor
bin/console cache:clear
```

Ab da braucht jeder Admin-Benutzer einen Code (per Mail, solange keine App eingerichtet ist). Vorher prüfen:

- Jeder Admin-Benutzer hat eine erreichbare Mailadresse.
- Der Shop verschickt Mails. Kann der Shop die Mail nicht senden, lehnt er die Anmeldung ab.

Hinweis für macOS: `tar` legt `._*`-Dateien an, die die Migration brechen. Beim Packen `COPYFILE_DISABLE=1` setzen oder die Dateien auf dem Server löschen.

## Authenticator-App einrichten

```bash
bin/console nfx:2fa:totp <benutzername> --issuer "Mein Shop"
```

Der Befehl gibt einen `otpauth://`-Link aus. Diesen als QR-Code in der App scannen. Mit `--remove` geht der Benutzer zurück auf den Code per Mail.

## Notschalter

Mit Serverzugang: `NFX_2FA_DISABLED=1` in die `.env` oder `.env.local` des Shops schreiben. Dann gilt wieder die normale Anmeldung ohne Code.

Plugin ganz entfernen: `bin/console plugin:uninstall NfxAdminTwoFactor`.

## Aufbau

| Datei | Aufgabe |
|---|---|
| `src/Auth/SecondFactorUserRepository.php` | Decorator auf den OAuth-`UserRepository`, prüft App- oder Mail-Code |
| `src/Auth/Totp.php` | TOTP nach RFC 6238 ohne Fremdbibliothek |
| `src/Migration/Migration1763030000AdminTwoFactor.php` | eigene Tabelle `nfx_admin_two_factor` (nicht in Custom Fields, die jeder Admin über die API lesen kann) |
| `src/Command/TotpCommand.php` | `nfx:2fa:totp` zum Einrichten und Entfernen der App |
| `src/Resources/views/administration/index.html.twig` | Codefeld auf der Login-Seite |

## Getestet

Mit Shopware 6.6.10.5 und 6.7.2.2, alle Fälle gleich:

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
