# VoteCount

Guide de démarrage local du backend Laravel et du frontend React.

## Prérequis

- PHP et Composer, compatibles avec `composer.json`.
- Node.js et npm.
- PostgreSQL accessible depuis le backend.
- Redis accessible depuis le backend pour Horizon et les files d’attente.

## Préparer le backend

Depuis le dossier `VoteCountProject3` :

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configurez ensuite dans `.env` la connexion PostgreSQL, Redis, les files
d’attente (`QUEUE_CONNECTION=redis`) et les variables Reverb. Créez la base
PostgreSQL configurée, puis appliquez les migrations :

```bash
php artisan migrate
```

## Démarrer le backend en local

Ouvrez quatre terminaux distincts, tous depuis `VoteCountProject3` :

```bash
# Terminal 1 — API HTTP Laravel
php artisan serve
```

```bash
# Terminal 2 — Horizon : workers des files et tableau de bord
php artisan horizon
```

```bash
# Terminal 3 — Scheduler : commandes planifiées et cycle de vie des tours
php artisan schedule:work
```

```bash
# Terminal 4 — Reverb : événements WebSocket et résultats en temps réel
php artisan reverb:start
```

`artisan serve` reçoit les requêtes HTTP. Horizon exécute et supervise les
jobs des files configurées dans `config/horizon.php`, notamment les calculs
de résultats. Il remplace ici `php artisan queue:work`; ne lancez pas les deux
commandes pour les mêmes files. `schedule:work` exécute les tâches planifiées
chaque minute, dont le démarrage et la fermeture automatiques des élections
et de leurs tours. Reverb diffuse les événements WebSocket.

Le scheduler local doit rester actif pour que les démarrages et clôtures
automatiques aient lieu. Son exécution peut avoir jusqu’à environ une minute
de décalage par rapport à l’heure configurée.

## Démarrer le frontend en local

Dans un autre terminal, depuis le dossier `frontendVoteCount` :

```bash
npm install
npm run dev
```

Ouvrez l’adresse indiquée par Vite, généralement <http://localhost:5173>.
Vérifiez que l’URL de l’API configurée pour le frontend pointe vers le backend
local (`http://127.0.0.1:8000` avec `artisan serve`).

## Scheduler en production

En production, faites exécuter le scheduler Laravel chaque minute par cron :

```cron
* * * * * cd /chemin/vers/VoteCountProject4/VoteCountProject3 && php artisan schedule:run >> /dev/null 2>&1
```

Horizon doit fonctionner sous un gestionnaire de processus (par exemple
Supervisor) afin d’être relancé après un arrêt. Reverb doit également rester
actif derrière le serveur et la configuration WebSocket prévus pour le
déploiement.
