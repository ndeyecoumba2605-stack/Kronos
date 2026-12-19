<?php

namespace Tests\Feature\Postgres;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'kronos_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();
        Sanctum::actingAs(User::where('role', 'ADMINISTRATEUR')->firstOrFail());
    }

    private function csv(array $lignes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('import.csv', implode("\n", array_map(fn ($l) => implode(';', $l), $lignes)));
    }

    private function envoyer(string $type, UploadedFile $fichier, bool $simulation)
    {
        return $this->post("/api/v1/imports/$type", ['fichier' => $fichier, 'simulation' => $simulation ? '1' : '0'], ['Accept' => 'application/json']);
    }

    private function compte(string $table): int
    {
        return DB::table($table)->count();
    }

    public function test_reserve_a_l_administrateur_et_liste_des_types(): void
    {
        $this->getJson('/api/v1/imports/types')->assertOk()->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.type', 'utilisateurs');
        Sanctum::actingAs(User::where('email', 'responsable@kronos.test')->first());
        $this->getJson('/api/v1/imports/types')->assertForbidden();
        $this->envoyer('salles', $this->csv([['numero', 'type', 'capacite'], ['Z1', 'SALLE', '10']]), true)->assertForbidden();
    }

    public function test_modeles_xlsx_et_csv(): void
    {
        $this->get('/api/v1/imports/salles/modele')->assertOk()->assertDownload('modele_import_salles.xlsx');
        $csv = $this->get('/api/v1/imports/salles/modele?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"numero";"type";"capacite"', $csv);
        $this->get('/api/v1/imports/inconnu/modele')->assertNotFound();
    }

    public function test_salles_simulation_puis_import_puis_reimport(): void
    {
        $avant = $this->compte('salle');
        $fichier = fn () => $this->csv([
            ['numero', 'type', 'capacite', 'equipements', 'accessible_pmr'],
            ['B101', 'SALLE', '40', 'Vidéoprojecteur|Tableau', 'oui'],
            ['B102', 'labo', '20', 'Ordinateurs', 'non'],
        ]);

        $this->envoyer('salles', $fichier(), true)->assertOk()
            ->assertJsonPath('a_creer', 2)->assertJsonPath('importe', false)->assertJsonPath('valide', true);
        $this->assertSame($avant, $this->compte('salle'));

        $this->envoyer('salles', $fichier(), false)->assertOk()->assertJsonPath('importe', true);
        $this->assertSame($avant + 2, $this->compte('salle'));
        $this->assertSame(2, DB::table('salle_equipement')->whereIn('salle_id', DB::table('salle')->where('numero', 'B101')->pluck('id'))->count());

        $this->envoyer('salles', $fichier(), false)->assertOk()
            ->assertJsonPath('a_creer', 0)->assertJsonCount(2, 'ignorees');
    }

    public function test_une_erreur_bloque_tout_et_indique_les_lignes(): void
    {
        $avant = $this->compte('salle');
        $fichier = $this->csv([
            ['numero', 'type', 'capacite'],
            ['C1', 'SALLE', '30'],
            ['C2', 'CAVE', '30'],
            ['C1', 'SALLE', '30'],
            ['C3', 'AMPHI', 'beaucoup'],
        ]);

        $this->envoyer('salles', $fichier, true)->assertOk()->assertJsonPath('valide', false)
            ->assertJsonPath('erreurs.0.ligne', 3)->assertJsonPath('erreurs.1.ligne', 4)->assertJsonPath('erreurs.2.ligne', 5);
        $this->envoyer('salles', $this->csv([['numero', 'type', 'capacite'], ['C1', 'SALLE', '30'], ['C2', 'CAVE', '30']]), false)
            ->assertUnprocessable()->assertJsonPath('code', 'IMPORT_REFUSE');
        $this->assertSame($avant, $this->compte('salle'));
    }

    public function test_personnel_mot_de_passe_genere_et_controles(): void
    {
        $entete = ['nom', 'prenom', 'email', 'role', 'mot_de_passe', 'actif', 'chef_departement'];
        $bon = $this->csv([$entete,
            ['Sow', 'Awa', 'awa.sow@kronos.test', 'ENSEIGNANT', '', '', ''],
            ['Ndiaye', 'Moussa', 'enseignant1@kronos.test', 'ENSEIGNANT', '', '', ''],
            ['Fall', 'Ali', 'ali.fall@kronos.test', 'responsable', 'Secret2026!', '', 'oui'],
        ]);
        $reponse = $this->envoyer('utilisateurs', $bon, false)->assertOk()
            ->assertJsonPath('a_creer', 2)->assertJsonCount(1, 'ignorees')->assertJsonCount(1, 'identifiants');

        $awa = User::where('email', 'awa.sow@kronos.test')->firstOrFail();
        $this->assertTrue(Hash::check($reponse->json('identifiants.0.mot_de_passe_temporaire'), $awa->mot_de_passe));
        $this->assertTrue((bool) User::where('email', 'ali.fall@kronos.test')->value('est_chef_departement'));

        $this->envoyer('utilisateurs', $this->csv([$entete,
            ['X', '', 'pas-un-email', 'ENSEIGNANT', '', '', ''],
            ['Y', '', 'y@kronos.test', 'PIRATE', '', '', ''],
            ['Z', '', 'z@kronos.test', 'ETUDIANT', '', '', ''],
            ['W', '', 'w@kronos.test', 'ENSEIGNANT', 'court', '', ''],
            ['V', '', 'v@kronos.test', 'ENSEIGNANT', '', '', 'oui'],
            ['U', '', 'u@kronos.test', 'ENSEIGNANT', '', '', ''],
            ['U2', '', 'u@kronos.test', 'ENSEIGNANT', '', '', ''],
        ]), true)->assertOk()->assertJsonPath('valide', false)->assertJsonCount(6, 'erreurs')
            ->assertJsonPath('erreurs.2.message', 'Rôle invalide. Valeurs possibles : ADMINISTRATEUR, RESPONSABLE, ENSEIGNANT, SCOLARITE. Les étudiants s’importent avec le type « Étudiants ».');
    }

    public function test_etudiants_rattaches_a_leur_promotion(): void
    {
        $entete = ['nom', 'prenom', 'email', 'matricule', 'filiere_code', 'promotion', 'annee', 'mot_de_passe', 'actif'];
        $reponse = $this->envoyer('etudiants', $this->csv([$entete,
            ['Ba', 'Omar', 'omar.ba@kronos.test', 'IMP-001', 'INFO-TEST', 'Licence 3', '', 'Secret2026!', ''],
            ['Sy', 'Aida', 'aida.sy@kronos.test', 'IMP-002', 'infoTest', 'Licence 3', '', '', ''],
            ['Dia', 'Lamine', 'lamine.dia@kronos.test', 'IMP-003', 'INFO-TEST', 'Licence 3', '2026-2027', '', ''],
        ]), true)->assertOk()->assertJsonPath('a_creer', 2)->assertJsonCount(1, 'erreurs');

        $this->envoyer('etudiants', $this->csv([$entete,
            ['Ba', 'Omar', 'omar.ba@kronos.test', 'IMP-001', 'INFO-TEST', 'Licence 3', '', 'Secret2026!', ''],
            ['Dia', 'Lamine', 'lamine.dia@kronos.test', 'IMP-003', 'INFO-TEST', 'Licence 3', '2026-2027', '', ''],
        ]), false)->assertOk()->assertJsonPath('importe', true)->assertJsonCount(1, 'identifiants');
        $omar = User::where('email', 'omar.ba@kronos.test')->firstOrFail();
        $this->assertSame('ETUDIANT', $omar->role);
        $this->assertSame('IMP-001', $omar->matricule);
        $this->assertNotNull($omar->promotion_id);

        // Matricule obligatoire, matricule déjà pris, promotion inconnue.
        $this->envoyer('etudiants', $this->csv([$entete,
            ['A', '', 'a@kronos.test', '', 'INFO-TEST', 'Licence 3', '', '', ''],
            ['B', '', 'b@kronos.test', 'IMP-001', 'INFO-TEST', 'Licence 3', '', '', ''],
            ['C', '', 'c@kronos.test', 'IMP-009', 'INFO-TEST', 'Master 9', '', '', ''],
        ]), true)->assertOk()->assertJsonCount(3, 'erreurs');
    }

    public function test_chaine_complete_filieres_promotions_modules_habilitations_groupes_annees_periodes(): void
    {
        $this->envoyer('filieres', $this->csv([['code', 'nom', 'responsable_email'], ['IA', 'Intelligence artificielle', 'responsable@kronos.test']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->envoyer('promotions', $this->csv([['filiere_code', 'nom', 'annee', 'effectif'], ['ia', 'Master 1', '2026-2027', '30']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->envoyer('modules', $this->csv([['filiere_code', 'intitule', 'volume_cm', 'volume_td', 'volume_tp', 'duree_seance'], ['IA', 'Apprentissage', '12', '6', '6', '2']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->envoyer('habilitations', $this->csv([['enseignant_email', 'filiere_code', 'module', 'types'], ['enseignant1@kronos.test', 'IA', 'Apprentissage', 'CM|TD']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->assertSame(2, DB::table('enseignant_module')->where('module_id', DB::table('module')->where('intitule', 'Apprentissage')->value('id'))->count());

        $this->envoyer('annees', $this->csv([['filiere_code', 'promotion', 'date_debut', 'date_fin_estimee'], ['IA', 'Master 1', '01/10/2026', '31/07/2027']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->assertSame('2026-10-01', substr(DB::table('annees_scolaires')->orderByDesc('id')->value('date_debut'), 0, 10));
        $this->envoyer('annees', $this->csv([['filiere_code', 'promotion', 'date_debut', 'date_fin_estimee'], ['INFO-TEST', 'Licence 3', '2027-01-01', '2027-12-31']]), true)
            ->assertOk()->assertJsonPath('a_creer', 0)->assertJsonCount(1, 'ignorees');
        $this->envoyer('annees', $this->csv([['filiere_code', 'promotion', 'libelle', 'date_debut', 'date_fin_estimee'], ['INFO-TEST', 'Licence 3', '2027-2028', '2027-10-01', '2028-07-31']]), true)
            ->assertOk()->assertJsonPath('valide', false);

        $this->envoyer('periodes', $this->csv([['type', 'debut', 'fin', 'libelle'], ['FERIE', '04/04/2027', '04/04/2027', 'Indépendance'], ['VACANCES', '2027-08-01', '2027-08-31', 'Été']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->assertSame(2, DB::table('periode_calendrier')->where('libelle', 'Indépendance')->orWhere('libelle', 'Été')->count());

        $this->envoyer('groupes', $this->csv([['filiere_code', 'promotion', 'groupe', 'matricule'], ['INFO-TEST', 'Licence 3', 'TP-Import', 'KRONOS-TEST-001'], ['INFO-TEST', 'Licence 3', 'TP-Import', 'KRONOS-TEST-002']]), true)
            ->assertOk()->assertJsonPath('a_creer', 2);
    }

    public function test_fichier_xlsx_avec_nombres_et_fichiers_invalides(): void
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray([['numero', 'type', 'capacite'], [101, 'SALLE', 50]]);
        $chemin = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        $this->envoyer('salles', new UploadedFile($chemin, 'salles.xlsx', null, null, true), false)->assertOk()->assertJsonPath('importe', true);
        $this->assertDatabaseHas('salle', ['numero' => '101', 'capacite' => 50]);

        $this->envoyer('salles', $this->csv([['numero', 'type'], ['D1', 'SALLE']]), true)
            ->assertUnprocessable()->assertJsonPath('erreurs.fichier.0', 'Colonnes obligatoires absentes : capacite.');
        $this->envoyer('salles', $this->csv([['numero', 'type', 'capacite']]), true)->assertUnprocessable();
        $this->envoyer('salles', UploadedFile::fake()->createWithContent('x.txt', 'abc'), true)->assertUnprocessable();
    }

    public function test_laboratoire_avec_filieres_autorisees(): void
    {
        $this->envoyer('salles', $this->csv([
            ['numero', 'type', 'capacite', 'filieres_acces'],
            ['LAB-X', 'LABO', '20', 'INFO-TEST'],
            ['SAL-X', 'SALLE', '20', 'INFO-TEST'],
            ['LAB-Y', 'LABO', '20', 'INCONNUE'],
        ]), true)->assertOk()->assertJsonPath('a_creer', 1)->assertJsonCount(2, 'erreurs');

        $this->envoyer('salles', $this->csv([['numero', 'type', 'capacite', 'filieres_acces'], ['LAB-X', 'LABO', '20', 'INFO-TEST']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->assertTrue(DB::table('acces_labo')->where('salle_id', DB::table('salle')->where('numero', 'LAB-X')->value('id'))->exists());
    }

    public function test_disponibilites_creneaux_absences_et_controles(): void
    {
        $entete = ['enseignant_email', 'nature', 'jour', 'heure_debut', 'heure_fin', 'modalite', 'date_debut', 'date_fin', 'motif'];
        $fichier = fn () => $this->csv([$entete,
            ['enseignant2@kronos.test', 'DISPONIBLE', 'Mercredi', '8h30', '12:00', 'EN_LIGNE', '', '', ''],
            ['enseignant2@kronos.test', '', '3', '14:00', '18:00', '', '', '', ''],
            ['enseignant2@kronos.test', 'INDISPONIBLE', '', '', '', '', '21/12/2026', '03/01/2027', 'Congés'],
        ]);

        $this->envoyer('disponibilites', $fichier(), false)->assertOk()->assertJsonPath('importe', true)->assertJsonPath('a_creer', 3);
        $id = User::where('email', 'enseignant2@kronos.test')->value('id');
        $this->assertDatabaseHas('disponibilite', ['enseignant_id' => $id, 'jour_semaine' => 3, 'modalite' => 'EN_LIGNE', 'heure_debut' => '08:30:00']);
        $this->assertDatabaseHas('disponibilite', ['enseignant_id' => $id, 'nature' => 'INDISPONIBLE', 'motif' => 'Congés']);
        $this->envoyer('disponibilites', $fichier(), false)->assertOk()->assertJsonPath('a_creer', 0)->assertJsonCount(3, 'ignorees');

        $this->envoyer('disponibilites', $this->csv([$entete,
            ['enseignant2@kronos.test', 'DISPONIBLE', 'Funday', '08:00', '12:00', '', '', '', ''],
            ['enseignant2@kronos.test', 'DISPONIBLE', 'lundi', '12:00', '08:00', '', '', '', ''],
            ['enseignant2@kronos.test', 'INDISPONIBLE', '', '', '', '', '2027-02-01', '2027-02-05', ''],
            ['etudiant1@kronos.test', 'DISPONIBLE', 'lundi', '08:00', '12:00', '', '', '', ''],
        ]), true)->assertOk()->assertJsonCount(4, 'erreurs');
    }

    public function test_modules_par_promotion_par_import(): void
    {
        $l2 = \App\Models\Promotion::create(['filiere_id' => DB::table('filiere')->where('code', 'INFO-TEST')->value('id'), 'nom' => 'Licence 2', 'annee' => '2026-2027', 'effectif' => 5, 'groupes_tp_fixes' => false]);

        // Création directe d'un module rattaché à des promotions.
        $this->envoyer('modules', $this->csv([
            ['filiere_code', 'intitule', 'volume_cm', 'volume_td', 'volume_tp', 'duree_seance', 'promotions'],
            ['INFO-TEST', 'Nouveau module', '4', '0', '0', '2', 'Licence 2'],
            ['INFO-TEST', 'Module fantôme', '4', '0', '0', '2', 'Master 9'],
        ]), true)->assertOk()->assertJsonPath('a_creer', 1)->assertJsonCount(1, 'erreurs');
        $this->envoyer('modules', $this->csv([
            ['filiere_code', 'intitule', 'volume_cm', 'volume_td', 'volume_tp', 'duree_seance', 'promotions'],
            ['INFO-TEST', 'Nouveau module', '4', '0', '0', '2', 'Licence 2'],
        ]), false)->assertOk()->assertJsonPath('importe', true);
        $this->assertTrue(DB::table('module_promotion')->where('promotion_id', $l2->id)
            ->where('module_id', DB::table('module')->where('intitule', 'Nouveau module')->value('id'))->exists());

        // Rattachement d'un module déjà existant.
        $fichier = fn () => $this->csv([
            ['filiere_code', 'module', 'promotion'],
            ['INFO-TEST', 'Génie logiciel', 'Licence 3'],
            ['INFO-TEST', 'Module inconnu', 'Licence 3'],
        ]);
        $this->envoyer('modules_promotions', $fichier(), true)->assertOk()->assertJsonPath('a_creer', 1)->assertJsonCount(1, 'erreurs');
        $this->envoyer('modules_promotions', $this->csv([['filiere_code', 'module', 'promotion'], ['INFO-TEST', 'Génie logiciel', 'Licence 3']]), false)
            ->assertOk()->assertJsonPath('importe', true);
        $this->envoyer('modules_promotions', $this->csv([['filiere_code', 'module', 'promotion'], ['INFO-TEST', 'Génie logiciel', 'Licence 3']]), false)
            ->assertOk()->assertJsonPath('a_creer', 0)->assertJsonCount(1, 'ignorees');
    }
}