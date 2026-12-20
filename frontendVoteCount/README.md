# Frontend VoteCount

Application React 19 servie par Vite. Les dépendances et scripts sont définis
dans `package.json`.

## Prérequis

- Node.js compatible avec Vite 8 (Node.js 20.19+ ou 22.12+).
- npm.
- Le backend VoteCount démarré, sauf pour les écrans qui ne font aucun appel
  à l’API.

## Installation et lancement local

Depuis le dossier `frontendVoteCount` :

```bash
npm install
cp .env.example .env
npm run dev
```

Vite affiche l’adresse locale, généralement <http://localhost:5173>.

Dans `.env`, vérifiez notamment `VITE_BACKEND_URL` et les paramètres
`VITE_REVERB_*`. `VITE_BACKEND_URL` doit pointer vers l’API locale. La clé
publique `VITE_REVERB_APP_KEY` doit correspondre à `REVERB_APP_KEY` du backend.
Ne mettez jamais le secret Reverb dans une variable `VITE_*` : ces variables
sont intégrées au code envoyé au navigateur. Ne commitez pas `.env`.

## Vérifications

```bash
npm run build
npm run lint
```

`build` vérifie la compilation de production. `lint` exécute ESLint. Pour
prévisualiser la compilation, lancez `npm run preview` après `npm run build`.

## Bibliothèques principales

- React et React Router pour l’interface et la navigation.
- Tailwind CSS v4 pour les styles.
- `lucide-react` pour les icônes.
- Laravel Echo et Pusher JS pour les événements Reverb en temps réel.
- Axios pour les appels API.
