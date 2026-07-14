

const ENDPOINT_PHP = "songo.php?api=1"; // URL de l'API PHP uniforme
let roleJoueur = 1; // 1 = Joueur Sud (Bas), 2 = Joueur Nord (Haut)

/**
 * Affiche les alertes de jeu ou les messages d'erreur d'arbitrage
 */
function afficherAlerteArbitrage(msg) {
    const messageDiv = document.getElementById("message");
    messageDiv.textContent = msg;
    messageDiv.style.color = "#cc3300";

    // Dissimulation automatique après 5 secondes
    setTimeout(function () {
        messageDiv.textContent = "";
    }, 5000);
}

/**
 * Synchronise l'état visuel du plateau HTML avec les données issues du serveur PHP
 */
function rafraichirTableauDeJeu() {
    fetch(ENDPOINT_PHP)
        .then(response => response.json())
        .then(data => {
            if (!data || !data.plateau) {
                if (data && data.message) {
                    document.getElementById("message").textContent = data.message;
                }
                return;
            }

            // Mise à jour des 14 cases (7 Sud, 7 Nord)
            for (let i = 0; i < 7; i++) {
                // --- ZONE SUD (Joueur 1 | Index 0 à 6) ---
                let valSud = data.plateau[i];
                let caseSud = document.getElementById(`sud-${i}`);
                let nbSud = document.getElementById(`gv-sud-${i}`);
                
                if (caseSud && nbSud) {
                    nbSud.textContent = valSud;
                    caseSud.classList.remove("vide", "active", "adverse");
                    
                    if (valSud === 0) {
                        caseSud.classList.add("vide");
                    } else if (data.tour === 1 && roleJoueur === 1 && data.statut !== "Terminé") {
                        caseSud.classList.add("active");
                    } else {
                        caseSud.classList.add("adverse");
                    }
                }

                // --- ZONE NORD (Joueur 2 | Index 7 à 13) ---
                let valNord = data.plateau[i + 7];
                let caseNord = document.getElementById(`nord-${i}`);
                let nbNord = document.getElementById(`gv-nord-${i}`);
                
                if (caseNord && nbNord) {
                    nbNord.textContent = valNord;
                    caseNord.classList.remove("vide", "active", "adverse");
                    
                    if (valNord === 0) {
                        caseNord.classList.add("vide");
                    } else if (data.tour === 2 && roleJoueur === 2 && data.statut !== "Terminé") {
                        caseNord.classList.add("active");
                    } else {
                        caseNord.classList.add("adverse");
                    }
                }
            }

            // Actualisation des scores globaux
            document.getElementById("score-sud").textContent = data.scoreJ1;
            document.getElementById("score-nord").textContent = data.scoreJ2;

            // Mise en surbrillance des boîtes de score selon le tour de rôle
            document.getElementById("box-sud").classList.toggle("actif", data.tour === 1);
            document.getElementById("box-nord").classList.toggle("actif", data.tour === 2);

            // Mise à jour de la barre d'informations supérieure
            document.getElementById("info-tour").textContent = data.tour === 1 ? "Sud" : "Nord";
            document.getElementById("info-etat").textContent = data.statut;

            // Gestion de l'affichage du pop-up de fin de partie
            const overlayFin = document.getElementById("overlay-fin");
            if (data.statut === "Terminé") {
                let jGagnant = (data.scoreJ1 >= 40) ? "Sud" : "Nord";
                let ptsGagnant = (data.scoreJ1 >= 40) ? data.scoreJ1 : data.scoreJ2;
                
                document.getElementById("modal-titre").textContent = `🏆 Victoire du Joueur ${jGagnant} !`;
                document.getElementById("modal-texte").textContent = `Félicitations, le camp ${jGagnant} remporte la partie avec ${ptsGagnant} graines capturées !`;
                overlayFin.classList.add("visible");
            } else {
                overlayFin.classList.remove("visible");
            }
        })
        .catch(error => console.error("Erreur de synchronisation réseau :", error));
}

/**
 * Soumet l'index physique de la case cliquée au serveur PHP via une requête POST
 */
function executerSemailles(indexSelectionne) {
    const formData = new URLSearchParams();
    formData.append('index', indexSelectionne);
    formData.append('joueur', roleJoueur);

    fetch(ENDPOINT_PHP, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(reponse => {
        if (reponse.success) {
            rafraichirTableauDeJeu();
            if (reponse.message) {
                // Notification si une règle spécifique (ex: anti-pillage) a annulé la récolte
                afficherAlerteArbitrage(reponse.message);
                document.getElementById("dernier-coup").textContent = reponse.message;
            } else {
                document.getElementById("dernier-coup").textContent = `Dernier coup joué par le Joueur ${roleJoueur === 1 ? 'Sud' : 'Nord'} (Case ${indexSelectionne})`;
            }
        } else {
            afficherAlerteArbitrage(reponse.message);
        }
    })
    .catch(error => console.error("Erreur d'envoi du coup :", error));
}

/**
 * Intercepteur global relié aux attributs onclick="jouer(joueur, index)" de ton HTML
 */
function jouer(numJoueur, indexVisuel) {
    if (numJoueur !== roleJoueur) {
        afficherAlerteArbitrage("⚠ Action impossible : Ce n'est pas votre camp !");
        return;
    }
    
    // Conversion de l'index visuel (0-6) en index physique serveur (0-13)
    let indexPhysique = (numJoueur === 1) ? indexVisuel : indexVisuel + 7;
    executerSemailles(indexPhysique);
}

/**
 * Réinitialise l'état de la partie sur le serveur
 */
function relancer() {
    fetch("songo.php?reset=1")
        .then(response => response.json())
        .then(data => {
            document.getElementById("dernier-coup").textContent = "— Aucun —";
            document.getElementById("message").textContent = "";
            rafraichirTableauDeJeu();
            if (data.message) {
                afficherAlerteArbitrage(data.message);
            }
        })
        .catch(error => console.error("Erreur lors du reset :", error));
}

// Initialisation au chargement complet de l'interface DOM
document.addEventListener("DOMContentLoaded", () => {
    // Attribution du rôle utilisateur via la boîte de dialogue
    let saisie = prompt("Choisissez votre rôle (1 pour Joueur SUD, 2 pour Joueur NORD) :");
    roleJoueur = (parseInt(saisie, 10) === 2) ? 2 : 1;

    document.getElementById("message").textContent = `Initialisation : Vous incarnez le Joueur ${roleJoueur === 1 ? 'SUD' : 'NORD'}.`;

    // Premier affichage et mise en place de la boucle de rafraîchissement (Polling à 700ms)
    rafraichirTableauDeJeu();
    setInterval(rafraichirTableauDeJeu, 700);
});