import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.jsx'
import { BrowserRouter } from 'react-router-dom'
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import api, { V1 } from './services/api/api';

const voterSessionToken = () => {
  try {
    return JSON.parse(sessionStorage.getItem('votecount_voter_session'))?.sessionToken;
  } catch {
    return undefined;
  }
};


window.Pusher = Pusher;
window.Echo = new Echo({
  broadcaster: 'reverb',
  key: import.meta.env.VITE_REVERB_APP_KEY,
  wsHost: import.meta.env.VITE_REVERB_HOST,
  wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
  wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
  forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
  enabledTransports: ['ws', 'wss'],

  // Les canaux privés sont autorisés par le backend soit avec la session
  // Laravel (dashboard), soit avec le session_token obtenu après l'OTP.
  authorizer: (channel) => ({
    authorize: async (socketId, callback) => {
      try {
        const response = await api.post(`${V1}/live-results/auth`, {
          socket_id: socketId,
          channel_name: channel.name,
          session_token: voterSessionToken(),
        });
        callback(null, response.data);
      } catch (error) {
        callback(error, null);
      }
    },
  }),
});

createRoot(document.getElementById('root')).render(
  <BrowserRouter>
    <App />
  </BrowserRouter>,
)
