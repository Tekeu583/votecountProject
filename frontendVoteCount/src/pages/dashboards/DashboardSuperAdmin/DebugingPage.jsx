import { useEffect } from "react";
import { FadeLoader } from "react-spinners";

// Même origine backend que le reste de l'app (services/api/api.js) —
// un localhost:8000 en dur ne fonctionnait qu'en développement local.
const BACKEND_URL = import.meta.env.VITE_BACKEND_URL ?? "http://localhost:8000";
const PULSE_URL = `${BACKEND_URL}/pulse`;

export default function DebugingPage() {
    useEffect(() => {
        window.open(PULSE_URL, "_blank");
    }, []);

    return (
        <div className="flex flex-col items-center justify-center h-screen">
            <FadeLoader color="var(--color-primary)" size={30} className="mx-auto" />
            Redirection vers Pulse...
            <a href={PULSE_URL} target="_blank" rel="noopener noreferrer" className="text-primary">
                Cliquez ici si la redirection ne fonctionne pas
            </a>
        </div>
    );
}
