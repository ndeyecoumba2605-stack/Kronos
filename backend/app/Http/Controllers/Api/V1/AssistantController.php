<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Assistant\Assistant;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    /** POST /assistant/ask {"question": "..."} */
    public function ask(Request $request, Assistant $assistant)
    {
        $request->merge(['question' => trim((string) $request->input('question'))]);
        $data = $request->validate(['question' => ['required', 'string', 'min:2', 'max:500']]);

        return response()->json($assistant->repondre($request->user(), $data['question']));
    }

    /** GET /assistant/suggestions : exemples de questions adaptés au rôle. */
    public function suggestions(Request $request)
    {
        $communes = ['Quels sont les prochains jours fériés ?', 'Comment fonctionne la messagerie ?'];
        $parRole = [
            'ETUDIANT' => ['Quel est mon planning demain ?', 'Quel est mon prochain cours ?', 'Ai-je cours cette semaine ?'],
            'ENSEIGNANT' => ['Quel est mon planning demain ?', 'Quel est mon prochain cours ?', 'Combien d’heures de TD reste-t-il pour le module Bases de données ?', 'Comment demander un changement de salle ?'],
            'RESPONSABLE' => ['Quelles salles de TP sont libres demain matin ?', 'Quels amphithéâtres sont libres lundi après-midi ?', 'Combien d’heures de CM reste-t-il pour le module Bases de données ?', 'Comment publier un emploi du temps ?'],
            'SCOLARITE' => ['Quelles salles sont occupées en ce moment ?', 'Quelles salles sont libres demain matin ?', 'La salle S101 est-elle occupée demain ?', 'Historique de la salle S101 la semaine dernière'],
            'ADMINISTRATEUR' => ['Quelles salles sont libres demain matin ?', 'Combien d’heures de TP reste-t-il pour le module Bases de données ?', 'Comment importer des étudiants ?'],
        ];

        return response()->json(['data' => array_merge($parRole[$request->user()->role] ?? [], $communes)]);
    }
}