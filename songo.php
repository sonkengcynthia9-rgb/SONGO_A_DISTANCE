<?php
/**
 * Songo - Édition Prestige (Backend Multi-joueurs)
 * Fichier : index.php
 */

// Si la requête est un GET standard sans paramètre d'API ou de reset, on sert le fichier HTML
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['api']) && !isset($_GET['reset'])) {
    header("Content-Type: text/html; charset=UTF-8");
    if (file_exists(__DIR__ . "/index.html")) {
        readfile(__DIR__ . "/index.html");
    } else {
        echo "Erreur : index.html introuvable dans ce répertoire.";
    }
    exit;
}

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");
header("Access-Control-Allow-Headers: Content-Type");

// Emplacement du fichier de persistance partagé sur le serveur htdocs
$fichier_jeu = __DIR__ . "/etat_jeu.json";

/**
 * Génère la structure de données initiale d'une nouvelle partie
 */
function genererNouvellePartie() {
    return [
        "plateau" => array_fill(0, 14, 5), // 14 cases garnies de 5 graines
        "scoreJ1" => 0,                    // Sud (Index 0 à 6)
        "scoreJ2" => 0,                    // Nord (Index 7 à 13)
        "tour"    => 1,                    // 1 = Sud, 2 = Nord
        "statut"  => "En cours"
    ];
}

// Ouverture sécurisée avec verrouillage exclusif (Anti-corruption)
$fp = fopen($fichier_jeu, "c+");
if (!$fp) {
    echo json_encode(["success" => false, "message" => "Erreur critique : Impossible d'accéder au fichier de jeu."]);
    exit;
}

flock($fp, LOCK_EX);

$taille = filesize($fichier_jeu);
$contenu = $taille > 0 ? fread($fp, $taille) : "";
$gameState = json_decode($contenu, true);

if (!$gameState) {
    $gameState = genererNouvellePartie();
}

// --- ROUTE DE RÉINITIALISATION (RESET) ---
if (isset($_GET['reset'])) {
    $gameState = genererNouvellePartie();
    
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($gameState));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    echo json_encode(array_merge(["success" => true, "message" => "Le tablier a été réinitialisé."], $gameState));
    exit;
}

// --- ROUTE D'INTERROGATION (GET POLLING) ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    flock($fp, LOCK_UN);
    fclose($fp);
    echo json_encode($gameState);
    exit;
}

// --- ROUTE DE TRAITEMENT DU COUP (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $indexCase = isset($_POST['index']) ? intval($_POST['index']) : -1;
    $idJoueur  = isset($_POST['joueur']) ? intval($_POST['joueur']) : -1;

    // 1. Contrôle du tour de rôle global
    if ($idJoueur !== $gameState['tour']) {
        flock($fp, LOCK_UN);
        fclose($fp);
        echo json_encode(["success" => false, "message" => "Interdit : Ce n'est pas votre tour de jouer !"]);
        exit;
    }

    // 2. Validation des index physiques du plateau
    if ($indexCase < 0 || $indexCase > 13) {
        flock($fp, LOCK_UN);
        fclose($fp);
        echo json_encode(["success" => false, "message" => "Erreur : Case inexistante."]);
        exit;
    }

    // 3. Règles territoriales strictes
    if ($idJoueur === 1 && ($indexCase < 0 || $indexCase > 6)) {
        flock($fp, LOCK_UN);
        fclose($fp);
        echo json_encode(["success" => false, "message" => "Faute : Vous êtes le Joueur SUD, jouez dans votre camp !"]);
        exit;
    }
    if ($idJoueur === 2 && ($indexCase < 7 || $indexCase > 13)) {
        flock($fp, LOCK_UN);
        fclose($fp);
        echo json_encode(["success" => false, "message" => "Faute : Vous êtes le Joueur NORD, jouez dans votre camp !"]);
        exit;
    }

    // 4. Présence de graines
    $grainesA_Semer = $gameState['plateau'][$indexCase];
    if ($grainesA_Semer === 0) {
        flock($fp, LOCK_UN);
        fclose($fp);
        echo json_encode(["success" => false, "message" => "Impossible : Cette case ne contient aucune graine !"]);
        exit;
    }

    // 5. APPLICATION DE LA RÈGLE DE SOLIDARITÉ
    $campAdverseVide = true;
    $debutAdversaire = ($idJoueur === 1) ? 7 : 0;
    $finAdversaire   = ($idJoueur === 1) ? 13 : 6;
    
    for ($k = $debutAdversaire; $k <= $finAdversaire; $k++) {
        if ($gameState['plateau'][$k] > 0) {
            $campAdverseVide = false;
            break;
        }
    }

    if ($campAdverseVide) {
        $indexSimule = $indexCase;
        $grainesSimulees = $grainesA_Semer;
        $nourritAdversaire = false;
        
        while ($grainesSimulees > 0) {
            $indexSimule = ($indexSimule - 1 + 14) % 14; 
            if ($indexSimule === $indexCase) continue; 
            if ($indexSimule >= $debutAdversaire && $indexSimule <= $finAdversaire) {
                $nourritAdversaire = true;
            }
            $grainesSimulees--;
        }

        if (!$nourritAdversaire) {
            $unCoupNourricierExiste = false;
            $debutMonCamp = ($idJoueur === 1) ? 0 : 7;
            $finMonCamp   = ($idJoueur === 1) ? 6 : 13;

            for ($c = $debutMonCamp; $c <= $finMonCamp; $c++) {
                $gMonCamp = $gameState['plateau'][$c];
                if ($gMonCamp > 0) {
                    $idxS = $c;
                    while ($gMonCamp > 0) {
                        $idxS = ($idxS - 1 + 14) % 14;
                        if ($idxS === $c) continue;
                        if ($idxS >= $debutAdversaire && $idxS <= $finAdversaire) {
                            $unCoupNourricierExiste = true;
                            break 2;
                        }
                        $gMonCamp--;
                    }
                }
            }

            if ($unCoupNourricierExiste) {
                flock($fp, LOCK_UN);
                fclose($fp);
                echo json_encode(["success" => false, "message" => "Solidarité : Vous devez impérativement nourrir votre adversaire affamé !"]);
                exit;
            }
        }
    }

    // 6. LOGIQUE DES SEMAILLES HORAIRES (Décrémentation des index)
    $gameState['plateau'][$indexCase] = 0; 
    $currentIndex = $indexCase;

    while ($grainesA_Semer > 0) {
        $currentIndex = ($currentIndex - 1 + 14) % 14; 
        if ($currentIndex === $indexCase) continue; 
        
        $gameState['plateau'][$currentIndex]++;
        $grainesA_Semer--;
    }

    // 7. CAPTURE ET RAFLE (Analyse rétrograde : Sens opposé au semis, donc +1)
    $cibleAdverse = false;
    if ($idJoueur === 1 && $currentIndex >= 7 && $currentIndex <= 13) $cibleAdverse = true;
    if ($idJoueur === 2 && $currentIndex >= 0 && $currentIndex <= 6) $cibleAdverse = true;

    $gainPotentiel = 0;
    $casesA_Vider = [];
    $indexRafle = $currentIndex;
    $rafleAdverse = $cibleAdverse;

    while ($rafleAdverse && $gameState['plateau'][$indexRafle] >= 2 && $gameState['plateau'][$indexRafle] <= 4) {
        if ($idJoueur === 1 && $indexRafle === 13) break; 
        if ($idJoueur === 2 && $indexRafle === 6) break;

        $gainPotentiel += $gameState['plateau'][$indexRafle];
        $casesA_Vider[] = $indexRafle;

        $indexRafle = ($indexRafle + 1) % 14; 
        $rafleAdverse = ($idJoueur === 1 && $indexRafle >= 7 && $indexRafle <= 13) || 
                        ($idJoueur === 2 && $indexRafle >= 0 && $indexRafle <= 6);
    }

    // Règle anti-famine totale suite à capture (Interdit d'affamer complètement)
    $grainesRestantesCampAdverse = 0;
    for ($i = $debutAdversaire; $i <= $finAdversaire; $i++) {
        $grainesRestantesCampAdverse += $gameState['plateau'][$i];
    }

    if ($gainPotentiel > 0 && $gainPotentiel === $grainesRestantesCampAdverse) {
        $gameState['tour'] = ($idJoueur === 1) ? 2 : 1;
        
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($gameState));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        
        echo json_encode(array_merge(["success" => true, "message" => "Interdit appliqué : Rafle annulée ! Vous ne pouvez pas piller tout son camp."], $gameState));
        exit;
    }

    // Encaissement des gains validés
    if (!empty($casesA_Vider)) {
        foreach ($casesA_Vider as $indexPrise) {
            if ($idJoueur === 1) {
                $gameState['scoreJ1'] += $gameState['plateau'][$indexPrise];
            } else {
                $gameState['scoreJ2'] += $gameState['plateau'][$indexPrise];
            }
            $gameState['plateau'][$indexPrise] = 0;
        }
    }

    // Vérification de la condition de fin de partie (Seuil de 40 graines)
    if ($gameState['scoreJ1'] >= 40 || $gameState['scoreJ2'] >= 40) {
        $gameState['statut'] = "Terminé";
    }

    // Changement de tour
    $gameState['tour'] = ($idJoueur === 1) ? 2 : 1;

    // Sauvegarde de l'état modifié
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($gameState));
    fflush($fp);
    
    flock($fp, LOCK_UN);
    fclose($fp);

    echo json_encode(array_merge(["success" => true], $gameState));
    exit;
}
?>