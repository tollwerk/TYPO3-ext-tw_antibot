# Datenschutz

`tw_antibot` verarbeitet personenbezogene Daten an drei Stellen: in den Sperren, im Gedächtnis für Inhalte und in den Namen der Schutzfelder.

## Sperren

Eine abgelehnte Einsendung sperrt den Client, wenn das Formular es so will. Der Datensatz der Sperre in der Tabelle `tx_twantibot_domain_model_blacklist` enthält:

- **die IP-Adresse des Clients,** die TYPO3 hinter den Proxys auflöst, denen es vertraut, damit weitere Aufrufe von dort den Hinweis bekommen;
- **die Einsendung,** also was das Formular unter seinem Scope gesendet hat, etwa Name, Mailadresse und Nachricht, damit die Redaktion beurteilen kann, ob ein Mensch oder eine Maschine sie geschickt hat. Die Werte der Felder unter `secrets` fehlen, beim Adapter für EXT:form auch die aller Passwortfelder;
- **den Grund der Ablehnung** und die Zeiten von Beginn und Ende.

Der Datensatz wird gelöscht, wenn die Sperre endet, spätestens nach `twAntibot.banPeriod`, oder sobald jemand ihn im Backend löscht. Mit `banPeriod` 0 bleibt er, bis jemand ihn löscht. Ein Formular mit `ban: false` legt keine Sperren an, und was an einer Prüfung unter `withoutBan` scheitert, auch nicht.

## Gedächtnis für Inhalte

Ein Formular mit `duplicates` merkt sich eine angenommene Einsendung, um denselben Inhalt nicht zweimal anzunehmen. Im Cache `tw_antibot` steht dazu nur ein Hash der Werte der Felder unter `parameters`, nicht die Werte selbst, und er verfällt nach `lifetime` Sekunden, als Vorgabe `twAntibot.duplicateLifetime`. TYPO3 beachtet einen verfallenen Eintrag nicht mehr, löscht ihn in der Datenbank aber erst mit der Zeitaufgabe „Garbage Collection“ für den Cache-Backend-Typ `Typo3DatabaseBackend`; jede Instanz braucht sie.

## Schutzfelder

Die Namen der Schutzfelder hängen von der Session der Person ab, mit `session: false` nicht. Die Signatur enthält einen HMAC der Session-ID und der Zeit, nicht die Session-ID selbst, und wird nirgends gespeichert.

## Log

Das Log nennt bei einer Ablehnung oder Sperre das Formular und den Grund, aber weder die IP-Adresse noch die Session-ID noch die Werte der Einsendung. Bei einer Einsendung, deren Schutzfelder bestanden, nennt es das Formular und die Sekunden, die es offen war.
