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
# Terminal 2 — Worker Laravel pour les files high et default
php artisan queue:work --queue=high,default
```

```bash
# Terminal 3 — Horizon : supervision et tableau de bord des workers Redis
php artisan horizon
```

```bash
# Terminal 4 — Scheduler : transitions automatiques des élections et des tours
php artisan schedule:work
```

`artisan serve` reçoit les requêtes HTTP de l’API. Le worker traite les jobs
des files `high` et `default`, notamment les calculs de résultats. Horizon
supervise les workers configurés dans `config/horizon.php` et expose son
tableau de bord pour suivre les files. Le scheduler lance chaque minute les
commandes planifiées, dont le démarrage et la fermeture automatiques des
élections et des tours.

Horizon lance lui-même des workers. Si tu l’utilises pour traiter toutes les
files, le terminal `queue:work` est redondant : utilise Horizon seul pour les
queues afin d’éviter de faire tourner deux pools de workers. Le terminal
`queue:work` reste utile si tu veux explicitement un worker séparé en plus de
ceux supervisés par Horizon.

Le serveur WebSocket Reverb est un processus supplémentaire uniquement si tu
veux tester les résultats diffusés en temps réel :

```bash
php artisan reverb:start
```

3- scheduler (indispensable — sans ça les élections ne démarrent/ne se ferment jamais automatiquement) :

la commande app/Console/Commands/ProcessElectionLifecycle.php (enregistrée dans routes/console.php) doit tourner chaque minute pour faire passer les élections de "published" à "ongoing" quand start_at arrive, et de "ongoing"/"published" à "closed" quand end_at arrive.

en développement (comme ci-dessus, terminal séparé) :

php artisan schedule:work

en production, ajouter cette ligne au crontab du serveur (crontab -e) :

* * * * * cd /chemin/vers/VoteCountProject3 && php artisan schedule:run >> /dev/null 2>&1

4- worker de file d'attente (indispensable — QUEUE_CONNECTION=redis, sans worker les jobs comme l'envoi d'OTP, le traitement des paiements ou les broadcasts temps réel ne sont jamais exécutés) :

IMPORTANT — certains jobs utilisent une file nommée "high" (ex: CalculateElectionResults, ImportCandidatesJob — voir `public string $queue` dans app/Jobs/*.php). `php artisan queue:work` seul n'écoute QUE la file "default" et ignore silencieusement "high" pour toujours (le job reste bloqué en attente, sans erreur, sans log) — toujours préciser `--queue=high,default`.

en développement (terminal séparé) :

php artisan queue:work --queue=high,default

en production, lancer avec un processus supervisé qui redémarre automatiquement (systemd/supervisor), pas juste la commande seule — sinon un crash du worker arrête silencieusement tous les jobs en arrière-plan. Exemple avec supervisor :

[program:votecount-worker]
command=php /chemin/vers/VoteCountProject3/artisan queue:work --queue=high,default --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
numprocs=2
