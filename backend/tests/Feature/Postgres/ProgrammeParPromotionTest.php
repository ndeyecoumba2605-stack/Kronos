<?php

namespace Tests\Feature\Postgres;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProgrammeParPromotionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $filiere;

    private int $l3;

    private int $l2;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'kronos_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();
        $this->filiere = (int) DB::table('filiere')->where('code', 'INFO-TEST')->value('id');
        $this->l3 = (int) DB::table('promotion')->where('nom', 'Licence 3')->value('id');
        $this->l2 = Promotion::create(['filiere_id' => $this->filiere, 'nom' => 'Licence 2', 'annee' => '2026-2027', 'effectif' => 10, 'groupes_tp_fixes' => false])->id;
    }

    private function connecter(string $nom): User
    {
        $u = User::where('email', "$nom@kronos.test")->firstOrFail();
        Sanctum::actingAs($u);

        return $u;
    }

    private function module(string $intitule = 'Génie logiciel'): int
    {
        return (int) DB::table('module')->where('intitule', $intitule)->value('id');
    }

    private function intitules(int $promotionId, string $options = ''): array
    {
        return collect($this->getJson("/api/v1/filieres/{$this->filiere}/modules?promotion_id=$promotionId$options")->assertOk()->json())
            ->pluck('intitule')->all();
    }

    public function test_modules_filtres_par_promotion(): void
    {
        $this->connecter('responsable');
        // Sans rattachement, un module est ouvert à toutes les promotions.
        $this->assertContains('Génie logiciel', $this->intitules($this->l2));

        $this->putJson('/api/v1/modules/'.$this->module().'/promotions', ['promotion_ids' => [$this->l3]])
            ->assertOk()->assertJsonPath('data.0.nom', 'Licence 3');

        $this->assertNotContains('Génie logiciel', $this->intitules($this->l2));
        $this->assertContains('Génie logiciel', $this->intitules($this->l3));
        $this->assertContains('Bases de données', $this->intitules($this->l2)); // module resté ouvert à toutes
        $this->assertContains('Génie logiciel', $this->intitules($this->l2, '&tous=1'));
        $module = collect($this->getJson("/api/v1/filieres/{$this->filiere}/modules?promotion_id={$this->l3}")->json())->firstWhere('intitule', 'Génie logiciel');
        $this->assertSame([$this->l3], $module['promotion_ids']);
    }

    public function test_droits_et_controles_du_rattachement(): void
    {
        $url = '/api/v1/modules/'.$this->module().'/promotions';
        $autre = Promotion::create([
            'filiere_id' => DB::table('filiere')->insertGetId(['code' => 'AUTRE', 'nom' => 'Autre']),
            'nom' => 'L1', 'annee' => '2026-2027', 'effectif' => 1, 'groupes_tp_fixes' => false,
        ]);

        $this->connecter('enseignant1');
        $this->putJson($url, ['promotion_ids' => []])->assertForbidden();
        $this->connecter('responsable');
        $this->putJson($url, ['promotion_ids' => [$autre->id]])->assertUnprocessable();

        // Une promotion qui a déjà des séances sur ce module ne peut plus être retirée.
        $this->putJson($url, ['promotion_ids' => [$this->l3, $this->l2]])->assertOk();
        $this->putJson($url, ['promotion_ids' => [$this->l2]])->assertUnprocessable();
        $this->putJson($url, ['promotion_ids' => []])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_seance_refusee_hors_programme(): void
    {
        $this->connecter('responsable');
        $this->putJson('/api/v1/modules/'.$this->module().'/promotions', ['promotion_ids' => [$this->l3]])->assertOk();
        $edt = $this->postJson('/api/v1/emplois-du-temps', ['semestre' => 'S1', 'filiere_id' => $this->filiere, 'semaine_debut' => '2027-01-18'])
            ->assertCreated()->json('id');
        $corps = fn (int $promotion) => [
            'module_id' => $this->module(), 'enseignant_id' => User::where('email', 'enseignant2@kronos.test')->value('id'),
            'promotion_id' => $promotion, 'type_seance' => 'TD', 'salle_id' => DB::table('salle')->where('numero', 'TEST-S101')->value('id'),
            'debut' => '2027-01-19 09:00:00', 'fin' => '2027-01-19 11:00:00',
        ];

        $this->postJson("/api/v1/emplois-du-temps/$edt/seances", $corps($this->l2))
            ->assertUnprocessable()->assertJsonPath('erreurs.module_id.0', 'Ce module n’est pas au programme de cette promotion.');
        $this->postJson("/api/v1/emplois-du-temps/$edt/seances", $corps($this->l3))->assertCreated();
    }

    public function test_un_emploi_du_temps_par_promotion(): void
    {
        $this->connecter('responsable');
        $base = ['semestre' => 'S1', 'filiere_id' => $this->filiere, 'semaine_debut' => '2027-01-25'];

        $edtL3 = $this->postJson('/api/v1/emplois-du-temps', $base + ['promotion_id' => $this->l3])
            ->assertCreated()->assertJsonPath('promotion.nom', 'Licence 3')->json('id');
        $this->postJson('/api/v1/emplois-du-temps', $base + ['promotion_id' => $this->l2])->assertCreated();
        $this->postJson('/api/v1/emplois-du-temps', $base + ['promotion_id' => $this->l3])->assertUnprocessable();
        $autre = Promotion::create([
            'filiere_id' => DB::table('filiere')->insertGetId(['code' => 'AUTRE', 'nom' => 'Autre']),
            'nom' => 'L1', 'annee' => '2026-2027', 'effectif' => 1, 'groupes_tp_fixes' => false,
        ]);
        $this->postJson('/api/v1/emplois-du-temps', ['semaine_debut' => '2027-02-01'] + $base + ['promotion_id' => $autre->id])->assertUnprocessable();
        $this->getJson("/api/v1/emplois-du-temps?filiere_id={$this->filiere}&promotion_id={$this->l2}")->assertJsonCount(1)->assertJsonPath('0.promotion.nom', 'Licence 2');

        $corps = [
            'module_id' => $this->module('Bases de données'), 'enseignant_id' => User::where('email', 'enseignant1@kronos.test')->value('id'),
            'type_seance' => 'CM', 'salle_id' => DB::table('salle')->where('numero', 'TEST-A101')->value('id'),
            'debut' => '2027-01-27 09:00:00', 'fin' => '2027-01-27 11:00:00',
        ];
        // La promotion de l'emploi du temps est reprise d'office ; une autre promotion est refusée.
        $this->postJson("/api/v1/emplois-du-temps/$edtL3/seances", $corps)->assertCreated()->assertJsonPath('promotion_id', $this->l3);
        $this->postJson("/api/v1/emplois-du-temps/$edtL3/seances", ['promotion_id' => $this->l2, 'debut' => '2027-01-28 09:00:00', 'fin' => '2027-01-28 11:00:00'] + $corps)
            ->assertUnprocessable();

        // Un étudiant ne voit que l'emploi du temps de sa promotion.
        DB::table('emploi_du_temps')->where('id', $edtL3)->update(['statut' => 'PUBLIE', 'date_publication' => '2027-01-20']);
        $this->connecter('etudiant1');
        $this->getJson("/api/v1/emplois-du-temps/$edtL3")->assertOk()->assertJsonPath('promotion.nom', 'Licence 3');
        DB::table('utilisateur')->where('email', 'etudiant1@kronos.test')->update(['promotion_id' => $this->l2]);
        $this->connecter('etudiant1'); // recharge l'utilisateur modifié
        $this->getJson("/api/v1/emplois-du-temps/$edtL3")->assertForbidden();
    }

    public function test_creation_d_un_module_avec_ses_promotions(): void
    {
        $this->connecter('responsable');
        $this->postJson("/api/v1/filieres/{$this->filiere}/modules", [
            'intitule' => 'Nouveau', 'volume_cm' => 4, 'volume_td' => 0, 'volume_tp' => 0, 'duree_seance' => 2, 'promotion_ids' => [$this->l2],
        ])->assertCreated()->assertJsonPath('promotion_ids', [$this->l2]);
        $this->assertNotContains('Nouveau', $this->intitules($this->l3));
    }
}