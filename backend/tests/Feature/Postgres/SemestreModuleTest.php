<?php

namespace Tests\Feature\Postgres;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SemestreModuleTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $filiere;

    private int $promotion;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'kronos_test') {
            $this->markTestSkipped('Lancer avec : php artisan test -c phpunit.pgsql.xml');
        }

        parent::setUp();
        $this->filiere = (int) DB::table('filiere')->where('code', 'INFO-TEST')->value('id');
        $this->promotion = (int) DB::table('promotion')->where('nom', 'Licence 3')->value('id');
    }

    private function connecter(string $email): void
    {
        Sanctum::actingAs(User::where('email', $email)->firstOrFail());
    }

    private function intitules(string $options = ''): array
    {
        return collect($this->getJson("/api/v1/filieres/{$this->filiere}/modules?promotion_id={$this->promotion}$options")->assertOk()->json())
            ->pluck('intitule')->all();
    }

    public function test_creation_modification_et_filtre_par_semestre(): void
    {
        $this->connecter('responsable@kronos.test');
        $corps = ['volume_cm' => 4, 'volume_td' => 0, 'volume_tp' => 0, 'duree_seance' => 2];

        $this->postJson("/api/v1/filieres/{$this->filiere}/modules", ['intitule' => 'Module S5', 'semestre' => 'S5'] + $corps)
            ->assertCreated()->assertJsonPath('semestre', 'S5');
        $this->postJson("/api/v1/filieres/{$this->filiere}/modules", ['intitule' => 'Module S3', 'semestre' => 'S3'] + $corps)->assertCreated();
        $this->postJson("/api/v1/filieres/{$this->filiere}/modules", ['intitule' => 'Module faux', 'semestre' => 'S9'] + $corps)->assertUnprocessable();

        $this->assertSame(['Module S5'], array_values(array_intersect($this->intitules('&semestre=S5'), ['Module S5', 'Module S3'])));
        $this->assertSame(['Module S5'], $this->intitules('&semestre=s5'));
        // Tri : S3 avant S5, puis les modules sans semestre à la fin.
        $tous = $this->intitules();
        $this->assertTrue(array_search('Module S3', $tous) < array_search('Module S5', $tous));
        $this->assertTrue(array_search('Module S5', $tous) < array_search('Génie logiciel', $tous));

        $id = DB::table('module')->where('intitule', 'Module S5')->value('id');
        $this->patchJson("/api/v1/modules/$id", ['semestre' => 'S6'])->assertOk()->assertJsonPath('semestre', 'S6');
        $this->patchJson("/api/v1/modules/$id", ['semestre' => null])->assertOk();
        $this->assertNull(DB::table('module')->where('id', $id)->value('semestre'));
        $this->patchJson("/api/v1/modules/$id", ['semestre' => 'S7'])->assertUnprocessable();
    }

    public function test_import_du_semestre(): void
    {
        $this->connecter('admin@kronos.test');
        $csv = fn (array $lignes) => UploadedFile::fake()->createWithContent('i.csv', implode("\n", array_map(fn ($l) => implode(';', $l), $lignes)));
        $envoyer = fn (string $type, $fichier, bool $simulation) => $this->post("/api/v1/imports/$type", ['fichier' => $fichier, 'simulation' => $simulation ? '1' : '0'], ['Accept' => 'application/json']);

        // À la création du module.
        $envoyer('modules', $csv([
            ['filiere_code', 'intitule', 'volume_cm', 'volume_td', 'volume_tp', 'duree_seance', 'semestre'],
            ['INFO-TEST', 'Importé', '4', '0', '0', '2', '4'],
            ['INFO-TEST', 'Mauvais', '4', '0', '0', '2', 'S9'],
        ]), true)->assertOk()->assertJsonPath('a_creer', 1)->assertJsonCount(1, 'erreurs');
        $envoyer('modules', $csv([
            ['filiere_code', 'intitule', 'volume_cm', 'volume_td', 'volume_tp', 'duree_seance', 'semestre'],
            ['INFO-TEST', 'Importé', '4', '0', '0', '2', '4'],
        ]), false)->assertOk()->assertJsonPath('importe', true);
        $this->assertSame('S4', DB::table('module')->where('intitule', 'Importé')->value('semestre'));

        // Sur un module existant, y compris déjà rattaché à la promotion.
        $ligne = ['INFO-TEST', 'Génie logiciel', 'Licence 3', '', 'S5'];
        $entete = ['filiere_code', 'module', 'promotion', 'annee', 'semestre'];
        $envoyer('modules_promotions', $csv([$entete, $ligne]), false)->assertOk()->assertJsonPath('importe', true);
        $this->assertSame('S5', DB::table('module')->where('intitule', 'Génie logiciel')->value('semestre'));
        $envoyer('modules_promotions', $csv([$entete, $ligne]), false)->assertOk()->assertJsonPath('a_creer', 0)->assertJsonCount(1, 'ignorees');
        $envoyer('modules_promotions', $csv([$entete, ['INFO-TEST', 'Génie logiciel', 'Licence 3', '', 'S6']]), false)
            ->assertOk()->assertJsonPath('a_creer', 1);
        $this->assertSame('S6', DB::table('module')->where('intitule', 'Génie logiciel')->value('semestre'));
        $envoyer('modules_promotions', $csv([$entete,
            ['INFO-TEST', 'Bases de données', 'Licence 3', '', 'S1'],
            ['INFO-TEST', 'Bases de données', 'Licence 3', '', 'S2'],
        ]), true)->assertOk()->assertJsonCount(1, 'erreurs');
    }
}