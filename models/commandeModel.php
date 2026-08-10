<?php

require_once(dirname(__DIR__).'/database.php');

function getStatistiques():array
{
    $pdo = connexionDB();

    $sqlNombre = "SELECT COUNT(*) AS nombreCommandes FROM commandes";
    $resultatNombre = query($pdo, $sqlNombre, true);

    $sqlEncours = "SELECT COALESCE(SUM(montant_restant), 0) AS encoursClientTotal FROM dettes";
    $resultatEncours = query($pdo, $sqlEncours, true);

    $sqlCa = "SELECT COALESCE(SUM(c.montant - COALESCE(d.montant_initial, 0)), 0) AS caEncaisseNet
              FROM commandes c
              LEFT JOIN dettes d ON d.commande_id = c.id";
    $resultatCa = query($pdo, $sqlCa, true);

    $pdo = null;

    return [
        'nombreCommandes'    => $resultatNombre['nombrecommandes'],
        'encoursClientTotal' => $resultatEncours['encoursclienttotal'],
        'caEncaisseNet'      => $resultatCa['caencaissenet'],
    ];
}

function getRegistreVentes():array
{
    $pdo = connexionDB();

    $sql= "SELECT 
    c.id,
    CONCAT('#CMD-', c.id) AS idCommande,
    cl.prenom,
    cl.nom,
    cl.telephone,
    c.montant AS totalFacture,
    c.modeReglement
FROM commandes c
INNER JOIN clients cl ON cl.id = c.client_id
ORDER BY c.id DESC";
$registreVentes = query($pdo,$sql,false);

$pdo = null;

return $registreVentes;

}

function getLigneCommandes():array
{
    $pdo = connexionDB();

    $sql = "
    SELECT
    lc.commande_id,
    p.nom AS produit,
    lc.qte,
    lc.prixUnitaire,
    (lc.qte * lc.prixUnitaire) AS sousTotal
FROM ligneCommandes lc
INNER JOIN produits p ON p.id = lc.produit_id
ORDER BY lc.commande_id";

$lignesParCommande = query($pdo,$sql,false);
$pdo = null;
return $lignesParCommande;
}

function getLignesCommandesGroupees(): array
{
    $lignes = getLigneCommandes();

    $lignesParCommande = [];
    foreach ($lignes as $ligne) {
        $lignesParCommande[$ligne['commande_id']][] = $ligne;
    }

    return $lignesParCommande;
}


function enregistrerVente( array $vente):array
{
    $pdo = connexionDB();
    try {
        $pdo->beginTransaction();

        $sqlCommande = "INSERT INTO commandes (client_id, montant, modeReglement) 
                     VALUES (:client_id, :montant, :modeReglement)
                     RETURNING id";

    $stmt = $pdo->prepare($sqlCommande);

    $stmt->execute([
        'client_id'     => $vente['client_id'],
        'montant'       => $vente['montant'],
        'modeReglement' => $vente['modeReglement'],
    ]);
     $ligne = $stmt->fetch();

    $idCommande = $ligne['id'];

    $sqlLigne = "INSERT INTO ligneCommandes (prixUnitaire, qte, commande_id, produit_id)
                VALUES (:prixUnitaire, :qte, :commande_id, :produit_id)";
    $sqlStock = "UPDATE produits SET qteStock = qteStock - :qte WHERE id = :produit_id";

        foreach ($vente['panier'] as $article) {
            executeUpdate($pdo, $sqlLigne, [
                'prixUnitaire' => $article['prix'],
                'qte'          => $article['qte'],
                'commande_id'  => $idCommande,
                'produit_id'   => $article['produit_id'],
            ]);

            executeUpdate($pdo, $sqlStock, [
                'qte'        => $article['qte'],
                'produit_id' => $article['produit_id'],
            ]);
        }

        if ($vente['montantVerse'] < $vente['montant']) {
            $montantDette = $vente['montant'] - $vente['montantVerse'];

            $sqlDette = "INSERT INTO dettes (commande_id, client_id, montant_initial, montant_restant)
                          VALUES (:commande_id, :client_id, :montant_initial, :montant_restant)";

            executeUpdate($pdo, $sqlDette, [
                'commande_id'     => $idCommande,
                'client_id'       => $vente['client_id'],
                'montant_initial' => $montantDette,
                'montant_restant' => $montantDette,
            ]);
        }
        $pdo->commit();



    } catch (Exception $e) {
        $pdo->rollBack();
        return ['succes' => false, 'erreur' => $e->getMessage()];
    }

    return $vente;
}