comment lancer le projet:

1- frontend:

ouvrer le terminale depuis le dossier frontendVotecount puis lancer la commande npm i,

ensuite lancer npm run dev et acceder a http://localhost:5173

2- backend:

ouvrer le terminale depuis VoteCountProject3 puis lancer **composer install**

ensuite lancer php artisan migrate en fin php artisan serve

Pour le backend en local, ouvrir quatre terminaux dans `VoteCountProject3` :

```bash
# Terminal 1 — API HTTP Laravel
php artisan serve
```

```bash
# Terminal 2 — Horizon : workers et tableau de bord des files Redis
php artisan horizon
```

```bash
# Terminal 3 — Scheduler : transitions automatiques des élections et des tours
php artisan schedule:work
```

```bash
# Terminal 4 — Serveur WebSocket pour les résultats en temps réel
php artisan reverb:start
```

`artisan serve` reçoit les requêtes HTTP de l’API. Le worker traite les jobs
des files `high` et `default` via Horizon, notamment les calculs de résultats.
Horizon supervise ces workers selon `config/horizon.php` et expose son tableau
de bord pour suivre les files. Le scheduler lance chaque minute les commandes
planifiées, dont le démarrage et la fermeture automatiques des élections et
des tours. Reverb diffuse les événements WebSocket, comme les résultats en
temps réel.

En production, le scheduler doit être appelé chaque minute par cron :

```cron
* * * * * cd /chemin/vers/VoteCountProject3 && php artisan schedule:run >> /dev/null 2>&1
```
