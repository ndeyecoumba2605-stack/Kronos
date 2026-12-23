<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CalendrierController;
use App\Http\Controllers\Api\V1\DemandeController;
use App\Http\Controllers\Api\V1\DisponibiliteController;
use App\Http\Controllers\Api\V1\EmploiDuTempsController;
use App\Http\Controllers\Api\V1\EmploiDuTempsPdfController;
use App\Http\Controllers\Api\V1\EnseignantController;
use App\Http\Controllers\Api\V1\EquipementController;
use App\Http\Controllers\Api\V1\FiliereController;
use App\Http\Controllers\Api\V1\GroupeController;
use App\Http\Controllers\Api\V1\ModuleController;
use App\Http\Controllers\Api\V1\ModuleSuppressionController;
use App\Http\Controllers\Api\V1\ModulePromotionController;
use App\Http\Controllers\Api\V1\MessagerieController;
use App\Http\Controllers\Api\V1\AssistantController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\AnneeScolaireController;
use App\Http\Controllers\Api\V1\FiliereEtudiantController;
use App\Http\Controllers\Api\V1\ModuleEnseignantController;
use App\Http\Controllers\Api\V1\ModuleGroupeVolumeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PeriodeCalendrierController;
use App\Http\Controllers\Api\V1\PromotionController;
use App\Http\Controllers\Api\V1\PropositionController;
use App\Http\Controllers\Api\V1\SalleController;
use App\Http\Controllers\Api\V1\SalleOccupationController;
use App\Http\Controllers\Api\V1\SeanceController;
use App\Http\Controllers\Api\V1\StatistiqueController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);

    Route::get('users', [UserController::class, 'index']);
    Route::get('exports/users.xlsx', [UserController::class, 'export']);
    Route::post('users', [UserController::class, 'store']);
    Route::get('users/{user}', [UserController::class, 'show']);
    Route::patch('users/{user}', [UserController::class, 'update']);
    Route::post('users/{user}/desactiver', [UserController::class, 'desactiver']);
    Route::put('users/{user}/role', [UserController::class, 'changerRole']);
    Route::put('users/{user}/autorisations', [UserController::class, 'authoriser']);

    Route::get('salles/occupation-temps-reel', [SalleOccupationController::class, 'index']);
    Route::get('salles', [SalleController::class, 'index']);
    Route::get('salles/libres', [SalleController::class, 'libres']);
    Route::post('salles', [SalleController::class, 'store']);
    Route::get('salles/{salle}', [SalleController::class, 'show']);
    Route::patch('salles/{salle}', [SalleController::class, 'update']);
    Route::get('salles/{salle}/historique', [SalleController::class, 'historique']);
    Route::put('salles/{salle}/equipements', [SalleController::class, 'equipements']);
    Route::post('salles/{salle}/desactiver', [SalleController::class, 'desactiver']);
    Route::get('equipements', [EquipementController::class, 'index']);
    Route::post('equipements', [EquipementController::class, 'store']);

    Route::get('filieres', [FiliereController::class, 'index']);
    Route::post('filieres', [FiliereController::class, 'store']);
    Route::patch('filieres/{id}', [FiliereController::class, 'update']);
    Route::get('filieres/{id}/modules', [FiliereController::class, 'modules']);
    Route::post('filieres/{id}/modules', [FiliereController::class, 'ajouterModule']);
    Route::put('filieres/{id}/labos', [FiliereController::class, 'autoriserLabos']);
    Route::get('filieres/{id}/promotions', [FiliereController::class, 'promotions']);
    Route::post('filieres/{id}/promotions', [FiliereController::class, 'ajouterPromotion']);

    Route::get('periodes-calendrier', [PeriodeCalendrierController::class, 'index']);
    Route::post('periodes-calendrier', [PeriodeCalendrierController::class, 'store']);
    Route::delete('periodes-calendrier/{id}', [PeriodeCalendrierController::class, 'destroy']);
    Route::get('messagerie/contacts', [MessagerieController::class, 'contacts']);
    Route::get('conversations', [MessagerieController::class, 'index']);
    Route::get('conversations/non-lus', [MessagerieController::class, 'nonLus']);
    Route::post('conversations', [MessagerieController::class, 'store']);
    Route::get('conversations/{id}/messages', [MessagerieController::class, 'messages']);
    Route::post('conversations/{id}/messages', [MessagerieController::class, 'envoyer'])->middleware('throttle:30,1');
    Route::post('conversations/{id}/lu', [MessagerieController::class, 'lu']);
    Route::post('conversations/{id}/sondages', [MessageController::class, 'creerSondage'])->middleware('throttle:10,1');
    Route::patch('messages/{id}', [MessageController::class, 'modifier']);
    Route::delete('messages/{id}', [MessageController::class, 'supprimer']);
    Route::post('messages/{id}/vote', [MessageController::class, 'voter']);
    Route::post('messages/{id}/cloturer', [MessageController::class, 'cloturer']);
    Route::get('pieces-jointes/{id}', [MessageController::class, 'fichier']);
    Route::get('imports/types', [ImportController::class, 'types']);
    Route::get('imports/{type}/modele', [ImportController::class, 'modele']);
    Route::post('imports/{type}', [ImportController::class, 'importer'])->middleware('throttle:20,1');
    Route::post('assistant/ask', [AssistantController::class, 'ask'])->middleware('throttle:10,1');
    Route::get('assistant/suggestions', [AssistantController::class, 'suggestions']);
    Route::get('annees-scolaires', [AnneeScolaireController::class, 'index']);
    Route::post('annees-scolaires', [AnneeScolaireController::class, 'store']);
    Route::patch('annees-scolaires/{id}', [AnneeScolaireController::class, 'update']);
    Route::get('filieres/{id}/etudiants', [FiliereEtudiantController::class, 'index']);
    Route::patch('promotions/{id}/delegue', [FiliereEtudiantController::class, 'delegue']);

    Route::get('enseignants', [EnseignantController::class, 'index']);
    Route::get('enseignants/{id}/disponibilites', [EnseignantController::class, 'disponibilites']);
    Route::post('enseignants/{id}/disponibilites', [EnseignantController::class, 'ajouterDisponibilite']);
    Route::delete('disponibilites/{disponibilite}', [DisponibiliteController::class, 'destroy']);

    Route::get('emplois-du-temps', [EmploiDuTempsController::class, 'index']);
    Route::get('exports/emplois-du-temps/pdf', EmploiDuTempsPdfController::class);
    Route::post('emplois-du-temps', [EmploiDuTempsController::class, 'store']);
    Route::get('emplois-du-temps/{id}', [EmploiDuTempsController::class, 'show']);
    Route::delete('emplois-du-temps/{id}', [EmploiDuTempsController::class, 'destroy']);
    Route::post('emplois-du-temps/{id}/publier', [EmploiDuTempsController::class, 'publier']);
    Route::post('emplois-du-temps/{id}/seances', [EmploiDuTempsController::class, 'ajouterSeance']);
    Route::post('emplois-du-temps/{id}/series', [EmploiDuTempsController::class, 'ajouterSerie']);

    Route::get('seances/{id}', [SeanceController::class, 'show']);
    Route::patch('seances/{id}', [SeanceController::class, 'modifier']);
    Route::post('seances/{id}/en-ligne', [SeanceController::class, 'passerEnLigne']);
    Route::post('seances/{id}/annuler', [SeanceController::class, 'annuler']);

    Route::post('demandes', [DemandeController::class, 'store']);
    Route::get('demandes', [DemandeController::class, 'index']);
    Route::post('demandes/{id}/accepter', [DemandeController::class, 'accepter']);
    Route::post('demandes/{id}/refuser', [DemandeController::class, 'refuser']);

    Route::get('propositions', [PropositionController::class, 'index']);
    Route::post('propositions', [PropositionController::class, 'store']);
    Route::post('propositions/{id}/accepter', [PropositionController::class, 'accepter']);
    Route::post('propositions/{id}/refuser', [PropositionController::class, 'refuser']);
    Route::post('propositions/{id}/valider', [PropositionController::class, 'valider']);
    Route::post('propositions/{id}/refuser-contre-proposition', [PropositionController::class, 'refuserContreProposition']);

    Route::get('calendrier/enseignants/{id}', [CalendrierController::class, 'enseignant']);
    Route::get('calendrier/salles', [CalendrierController::class, 'salles']);
    Route::get('calendrier/promotions/{id}', [CalendrierController::class, 'promotion']);
    Route::get('calendrier/etudiants/{id}', [CalendrierController::class, 'etudiant']);

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/{id}/lue', [NotificationController::class, 'marquerCommeLue']);
    Route::get('statistiques/occupation', [StatistiqueController::class, 'tauxOccupation']);

    Route::patch('promotions/{id}', [PromotionController::class, 'update']);
    Route::get('promotions/{id}/groupes', [PromotionController::class, 'groupes']);
    Route::get('promotions/{id}/etudiants', [PromotionController::class, 'etudiants']);
    Route::post('promotions/{id}/groupes', [PromotionController::class, 'ajouterGroupe']);
    Route::post('promotions/{id}/groupes/repartition', [PromotionController::class, 'repartirGroupes']);
    Route::put('groupes/{id}/etudiants', [GroupeController::class, 'affecterEtudiants']);
    Route::patch('modules/{id}', [ModuleController::class, 'update']);
    Route::delete('modules/{id}', ModuleSuppressionController::class);
    Route::get('modules/{id}/enseignants', [ModuleEnseignantController::class, 'index']);
    Route::put('modules/{id}/enseignants', [ModuleEnseignantController::class, 'update']);
    Route::get('modules/{id}/promotions', [ModulePromotionController::class, 'index']);
    Route::put('modules/{id}/promotions', [ModulePromotionController::class, 'update']);
    Route::patch('modules/{moduleId}/groupes/{groupeId}/volumes', [ModuleGroupeVolumeController::class, 'update']);
});