# MEDICA FASO — Plateforme de maintenance biomédicale

Plateforme de gestion de la maintenance des équipements de laboratoire, construite d’après les maquettes « Plateforme de maintenance MEDICA FASO ».

- **Stack** : Laravel 13 · Inertia v3 · Vue 3 · Tailwind v4 · MySQL 8 (Laragon)
- **Modules** : parc des équipements, dossier de l’équipement, documentation indexée page par page, demandes et signalements, système expert à règles explicites, interventions, maintenance préventive, pièces de rechange, tableau de bord, notifications (plateforme, e-mail, SMS), administration et journal d’activité.
- **Identifiants** : toutes les tables utilisent une clé primaire **UUID** (UUIDv7 ordonnée dans le temps, trait `HasUuids`), y compris les clés étrangères et les relations polymorphes. Les URL lisibles restent basées sur les codes métier (`/equipements/EQ-0012`, `/demandes/DEM-041`) ; les autres ressources sont adressées par leur UUID.
- **QR codes** : un QR code par équipement, à coller sur l’appareil, et un par établissement, à afficher à l’accueil. Après un scan, on peut signaler une panne **sans compte** : l’établissement, la ville et la machine sont reconnus. La personne suit ensuite sa demande grâce à un lien privé.
- **Page d’accueil publique** (`/`) : scanner le QR code avec la caméra, importer une photo ou une capture d’écran du QR code, ou se connecter. Le chemin `/qr/...` est lu quel que soit le domaine imprimé sur l’étiquette.
- **Configuration** (`/configuration`, administrateur) : établissements (avec leur QR code et leurs étiquettes) et catégories d’équipement. Une suppression est refusée tant que l’élément est utilisé.
- **Exports Excel** (`.xlsx`) : parc des équipements, demandes (avec les filtres en cours) et maintenance préventive.
- **Assistant documentaire** (`/assistant`, tous les rôles) : répond uniquement à partir des pages des documents déposés sur la plateforme, en citant chaque source. Voir plus bas.

## Assistant documentaire (IA)

1. La question est cherchée dans les pages indexées des documents visibles par l’utilisateur : ceux de l’appareil choisi, plus les documents généraux de sa catégorie. Un utilisateur d’établissement ne voit que les documents de son site.
2. Les six pages les plus pertinentes sont envoyées à l’API Claude (`claude-sonnet-5-5`, Sonnet 5.5), avec la consigne de répondre seulement à partir de ces extraits et de citer leurs numéros. **Aucune recherche sur Internet** n’est faite et aucun outil n’est donné au modèle.
3. Chaque réponse affiche ses sources ; un clic ouvre le document à la bonne page.

Activation : renseignez la clé dans `.env`, puis videz le cache de configuration.

```powershell
php artisan config:clear
```

```dotenv
ANTHROPIC_API_KEY=votre-cle
ANTHROPIC_MODEL=claude-sonnet-5-5
```

Sans clé, ou si l’API est injoignable, l’assistant passe en **mode extraits** : il affiche les passages pertinents sans les reformuler. Les questions sont journalisées dans la table `assistant_queries` et limitées à 10 par minute et 200 par jour par compte.

## Lancer le projet

Prérequis : Laragon démarré (MySQL sur 127.0.0.1:3306, utilisateur `root` sans mot de passe), PHP 8.4 ou plus (extensions gd, zip, pdo_mysql, mbstring, dom, xmlreader, zlib), Node 20 ou plus.

```powershell
composer install
npm install
php artisan migrate:fresh --seed   # crée la base « medica » avec les données de démonstration
npm run build
php artisan serve
```

Ouvrez ensuite http://127.0.0.1:8000.

Pendant le développement, `npm run dev` remplace `npm run build`.

## Comptes de démonstration

Tous les comptes utilisent le mot de passe défini dans `database/seeders/ParkSeeder.php` (constante `DEMO_PASSWORD`). **Changez-le avant toute mise en ligne.**

Page de connexion : http://127.0.0.1:8000/connexion. Le champ accepte l’e-mail **ou** l’identifiant court.

| E-mail | Identifiant | Rôle | Périmètre |
|---|---|---|---|
| `admin@medicafaso.bf` | `admin` | Administrateur | Comptes, droits, établissements, QR codes, paramètres |
| `k.sawadogo@medicafaso.bf` | `k.sawadogo` | Responsable | Tableau de bord, suivi des demandes, préventif |
| `a.ouedraogo@medicafaso.bf` | `a.ouedraogo` | Technicien | Diagnostic, interventions, règles, pièces |
| `f.compaore@site-a.bf` | `f.compaore` | Utilisateur · Site A | Signaler, suivre ses demandes, consulter son parc |
| `s.traore@site-b.bf` | `s.traore` | Utilisateur · Site B | Idem, limité au site B |
| `m.kabore@site-c.bf` | `m.kabore` | Utilisateur · Site C | Compte **désactivé** (test du refus de connexion) |

Pour tester un QR code sans téléphone : ouvrez la fiche d’un équipement, puis le bouton **Tester** dans le bloc « QR code de l’appareil ».

## Parcours principal

1. **Signalement** par un compte (`/signaler`) ou par QR code (`/qr/e/{jeton}`), en 4 étapes : équipement, symptômes, questions ciblées, détails.
2. **Analyse automatique** : les règles validées sont évaluées et produisent des hypothèses classées, avec leur justification, les vérifications à faire et les pages du manuel. Si aucune règle ne s’applique, le cas est marqué « non couvert ».
3. **Priorité** calculée par les règles P-01 à P-05, et **transmission** au technicien le moins chargé (notification, plus SMS si la demande est urgente).
4. **Décision du technicien** : confirmer, corriger, rejeter ou demander une précision. Une demande de précision met la demande en attente ; la réponse du demandeur la renvoie au technicien.
5. **Intervention** : pièces déduites du stock, état de l’équipement mis à jour, plan préventif marqué comme réalisé, avis sur la règle, clôture de la demande.

## Tâches planifiées

```powershell
php artisan schedule:work
```

- `medica:alerts` (tous les jours à 8 h) : échéances préventives (J-15, jour J, retard).
- `medica:backup` (tous les jours à 3 h) : sauvegarde mysqldump dans `storage/app/backups`.

En production, ajoutez une tâche planifiée Windows (ou un cron) qui exécute `php artisan schedule:run` chaque minute.

## Déploiement sur Railway

Railway construit l’application avec Railpack (PHP 8.4, extensions lues dans `composer.json`) et lance `php artisan migrate --force` à chaque démarrage.

1. Ajoutez un service **MySQL** au projet.
2. Dans les variables du service de l’application, ajoutez :
   - `DB_URL` = référence à `MYSQL_URL` du service MySQL (`${{MySQL.MYSQL_URL}}`) ;
   - `APP_KEY` (celle de votre `.env`, ou une nouvelle via `php artisan key:generate --show`) ;
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://votre-domaine` ;
   - `ANTHROPIC_API_KEY` pour l’assistant.
3. Données de démonstration, une seule fois : dans Settings → Deploy → Pre-deploy Command, mettez `php artisan migrate --force && php artisan db:seed --force` (cette commande s’exécute avant le démarrage, donc avant les migrations automatiques), redéployez, puis **retirez la commande** (sinon les données seraient réinsérées à chaque déploiement).

Sans variable `DB_*`, la configuration lit aussi directement les variables `MYSQL_URL`, `MYSQLHOST`, etc. si elles sont présentes.

## Tests

```powershell
php artisan test
```

Les tests s’exécutent sur une base séparée `medica_test`, à créer une seule fois dans Laragon. Ils ne touchent pas aux données de démonstration. Ils couvrent l’ouverture de chaque écran pour chaque rôle, le signalement par QR code (appareil et établissement), l’anti-robot, la régénération d’un QR code, la décision puis l’intervention, la gestion du stock, la demande de précision, les transitions de statut, le cycle de vie d’une règle, les garde-fous de l’administration et de la configuration, la suppression d’un équipement, les exports Excel, la pagination du préventif, la modification d’un document et l’assistant documentaire (en mode extraits : aucun appel à l’API pendant les tests).

## Limites connues

- **SMS** : ils sont écrits dans `storage/logs/sms.log` (`SMS_DRIVER=log`). Pour un envoi réel, branchez l’API d’un opérateur dans `app/Notifications/Channels/SmsChannel.php`.
- **E-mails** : ils partent dans le journal (`MAIL_MAILER=log`). Configurez un serveur SMTP dans `.env` pour un envoi réel.
- **QR codes et téléphone** : les liens utilisent `APP_URL`. Pour scanner depuis un téléphone, mettez dans `APP_URL` l’adresse IP du poste sur le réseau local ou le domaine de production, lancez `php artisan serve --host=0.0.0.0`, puis réimprimez les étiquettes.
- **Caméra** : le navigateur n’autorise la caméra que sur `localhost` ou en HTTPS. Sur une adresse IP du réseau local en HTTP, le bouton caméra affiche un message et l’import d’une photo du QR code reste disponible ; l’appareil photo natif du téléphone lit aussi les étiquettes.
- **Suppression d’un équipement** : refusée s’il a des demandes ou des interventions (historique de maintenance) ; passez-le plutôt à l’état « Hors service ».
- **Données des maquettes** : les valeurs « à compléter » des maquettes (adresses, références des pièces, certains numéros de série) restent à remplacer par les vraies données.
- **Documents de démonstration** : leur texte est indexé, mais aucun fichier PDF n’est déposé. Les PDF que vous ajoutez sont indexés automatiquement ; les documents scannés (images) ne le sont pas, car il n’y a pas d’OCR.
