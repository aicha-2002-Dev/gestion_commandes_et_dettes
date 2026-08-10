<?php
require_once((__DIR__)."/models/commandeModel.php");


function commande()
{
   $statistiques = getStatistiques(); 
   $registreVentes = getRegistreVentes();
   $lignesParCommande = getLignesCommandesGroupees();

   require_once __DIR__.'/views/ventePros.html.php';
}

function saveVente()
{
    $donneesRecues = json_decode(file_get_contents('php://input'), true);
    $resultat = enregistrerVente($donneesRecues);
    header('Content-Type: application/json');
    echo json_encode($resultat);
}

