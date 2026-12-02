<?php

namespace Tests\Feature;

use App\Events\Project\CardChanged;
use App\Models\Card;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonalCollaborationTest extends TestCase
{
    use RefreshDatabase;

    public function test_minhas_tarefas_separa_periodos_e_so_mostra_responsavel_atual(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $column = $this->column($project, 'Backlog');
        foreach (['2026-11-30', '2026-12-01', '2026-12-02', null] as $date) {
            $project->cards()->create(['title' => 'Minha', 'assignee_id' => $user->id, 'board_column_id' => $column->id, 'due_date' => $date]);
        }
        $project->cards()->create(['title' => 'Concluída', 'assignee_id' => $user->id, 'board_column_id' => $column->id, 'due_date' => '2026-11-30', 'completed_at' => now()]);
        $project->cards()->create(['title' => 'Outra pessoa', 'assignee_id' => User::factory()->create()->id, 'board_column_id' => $column->id]);
        $deleted = $project->cards()->create(['title' => 'Excluída', 'assignee_id' => $user->id, 'board_column_id' => $column->id]);
        $deleted->delete();
        $archived = $this->makeProject($user, 'Arquivado');
        $archived->update(['is_archived' => true]);
        $archived->cards()->create(['title' => 'Arquivada', 'assignee_id' => $user->id, 'board_column_id' => $this->column($archived, 'Backlog')->id]);

        $response = $this->getJson('/api/my-tasks?per_page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 4)->assertJsonPath('meta.last_page', 2)->assertJsonPath('today', '2026-12-01')
            ->assertJsonPath('summary', ['all' => 4, 'overdue' => 1, 'today' => 1, 'upcoming' => 1, 'no_date' => 1, 'completed' => 1])
            ->assertJsonPath('data.0.due_bucket', 'overdue')->assertJsonPath('data.1.due_bucket', 'today')
            ->assertJsonPath('data.0.project.uuid', $project->uuid)->assertJsonPath('data.0.column.uuid', $column->uuid);
        $this->assertNotNull($response->json('links.next'));
        foreach (['overdue', 'today', 'upcoming', 'no_date', 'completed'] as $bucket) {
            $this->getJson('/api/my-tasks?bucket='.$bucket)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.due_bucket', $bucket)->assertJsonPath('summary.all', 4);
        }
        $this->getJson('/api/my-tasks?per_page=2&page=2')->assertOk()->assertJsonPath('data.1.due_bucket', 'no_date');
    }

    public function test_filtros_resumo_validacao_e_permissao_de_minhas_tarefas(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $project->cards()->create(['title' => 'Revisar API', 'priority' => 'high', 'assignee_id' => $user->id,
            'board_column_id' => $this->column($project, 'Backlog')->id]);
        $project->cards()->create(['title' => 'Outra', 'assignee_id' => $user->id,
            'board_column_id' => $this->column($project, 'Backlog')->id]);
        $url = '/api/my-tasks?search=API&priority=high&project_uuid='.$project->uuid;
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('summary.all', 1);
        $this->getJson('/api/my-tasks?project_uuid='.Str::uuid())->assertOk()->assertJsonCount(0, 'data');
        foreach (['per_page=101', 'per_page=0', 'page=0', 'bucket=invalid', 'priority=invalid', 'project_uuid=invalid', 'assignee_uuid='.$user->uuid] as $query) {
            $this->getJson('/api/my-tasks?'.$query)->assertUnprocessable();
        }
        $this->actingAsUserWith([]);
        $this->getJson('/api/my-tasks')->assertForbidden();
    }

    public function test_checklist_cria_edita_ordena_conta_e_nao_altera_metricas_ou_wip(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $column = $this->column($project, 'Backlog');
        $column->update(['wip_limit' => 1]);
        $card = $project->cards()->create(['title' => 'Com etapas', 'assignee_id' => $user->id, 'board_column_id' => $column->id]);
        Event::fake([CardChanged::class]);
        $url = "/api/cards/{$card->uuid}/checklist";
        $a = $this->postJson($url, ['title' => 'Planejar'])->assertCreated()->assertJsonPath('data.is_completed', false)->json('data');
        $b = $this->postJson($url, ['title' => 'Entregar'])->assertCreated()->assertJsonPath('data.position', 1)->json('data');
        $this->putJson($url.'/'.$a['uuid'], ['is_completed' => true])->assertOk()->assertJsonPath('data.is_completed', true);
        $this->assertNotNull($card->checklistItems()->where('uuid', $a['uuid'])->first()->completed_at);
        $this->putJson($url.'/'.$a['uuid'], ['title' => 'Planejar escopo'])->assertOk()->assertJsonPath('data.is_completed', true);
        $this->patchJson($url.'/reorder', ['item_uuids' => [$b['uuid'], $a['uuid']]])->assertOk()
            ->assertJsonPath('data.0.uuid', $b['uuid'])->assertJsonPath('data.1.position', 1);
        $this->getJson('/api/cards/'.$card->uuid)->assertOk()->assertJsonPath('data.checklist_items_count', 2)->assertJsonPath('data.checklist_completed_count', 1);
        $this->getJson('/api/my-tasks')->assertOk()->assertJsonPath('data.0.checklist_completed_count', 1);
        $this->getJson('/api/projects/'.$project->uuid.'/cards')->assertOk()->assertJsonPath('data.0.checklist_items_count', 2);
        $this->getJson('/api/projects/'.$project->uuid.'/board')->assertOk()->assertJsonPath('data.columns.0.cards.0.checklist_completed_count', 1);
        $this->getJson('/api/projects/'.$project->uuid.'/metrics')->assertOk()->assertJsonPath('data.cards_total', 1)->assertJsonPath('data.cards_done', 0);
        $this->assertSame(1, $column->cards()->count());
        $this->assertSame(0, $card->movements()->count());
        $this->putJson($url.'/'.$a['uuid'], ['is_completed' => false])->assertOk()->assertJsonPath('data.completed_at', null);
        $this->deleteJson($url.'/'.$b['uuid'])->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.position', 0);
        Event::assertDispatchedTimes(CardChanged::class, 7);
    }

    public function test_checklist_rejeita_item_de_outra_tarefa_reordenacao_parcial_e_dados_invalidos(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $a = $project->cards()->create(['title' => 'A', 'board_column_id' => $this->column($project, 'Backlog')->id]);
        $b = $project->cards()->create(['title' => 'B', 'board_column_id' => $this->column($project, 'Backlog')->id]);
        $item = $a->checklistItems()->create(['title' => 'Etapa']);
        $url = "/api/cards/{$b->uuid}/checklist";
        $this->putJson($url.'/'.$item->uuid, ['title' => 'Inválido'])->assertNotFound();
        $this->deleteJson($url.'/'.$item->uuid)->assertNotFound();
        $this->patchJson($url.'/reorder', ['item_uuids' => [$item->uuid]])->assertUnprocessable();
        $this->patchJson("/api/cards/{$a->uuid}/checklist/reorder", ['item_uuids' => []])->assertUnprocessable();
        $this->patchJson("/api/cards/{$a->uuid}/checklist/reorder", ['item_uuids' => [$item->uuid, $item->uuid]])->assertUnprocessable();
        $this->patchJson($url.'/reorder', ['item_uuids' => ['x' => $item->uuid]])->assertUnprocessable();
        $this->postJson($url, ['title' => ' '])->assertUnprocessable();
        $this->postJson($url, ['title' => str_repeat('a', 256)])->assertUnprocessable();
        $this->putJson("/api/cards/{$a->uuid}/checklist/{$item->uuid}", ['is_completed' => 'invalid'])->assertUnprocessable();
        $copy = $this->postJson("/api/cards/{$a->uuid}/duplicate")->assertCreated()->assertJsonPath('data.checklist_items_count', 0);
        $a->delete();
        $this->getJson("/api/cards/{$a->uuid}/checklist")->assertNotFound();
        $this->actingAsUserWith([]);
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, ['title' => 'Etapa'])->assertForbidden();
    }

    public function test_mencoes_notificam_uma_vez_sem_duplicar_aviso_normal_e_edicao_so_notifica_novos(): void
    {
        $actor = $this->actingAsUserWith();
        $mentioned = $this->eligibleUser();
        $other = $this->eligibleUser();
        $project = $this->makeProject($actor);
        $card = $project->cards()->create(['title' => 'Colaboração', 'board_column_id' => $this->column($project, 'Backlog')->id,
            'created_by' => $actor->id, 'assignee_id' => $mentioned->id]);
        $token = '@['.$mentioned->name.']('.$mentioned->uuid.')';
        $self = '@['.$actor->name.']('.$actor->uuid.')';
        $body = $token.' revise '.$token.' com '.$self;
        $comment = $this->postJson("/api/cards/{$card->uuid}/comments", ['body' => $body])->assertCreated()
            ->assertJsonCount(2, 'data.mentions')->json('data');
        $this->assertSame(1, $mentioned->notifications()->count());
        $this->assertSame('card_mentioned', $mentioned->notifications()->first()->data['type']);
        $this->assertSame($comment['uuid'], $mentioned->notifications()->first()->data['comment_uuid']);
        $this->assertStringNotContainsString($mentioned->uuid, $mentioned->notifications()->first()->data['comment_excerpt']);
        $this->assertSame(0, $actor->notifications()->count());
        $this->putJson('/api/comments/'.$comment['uuid'], ['body' => $body.' editado'])->assertOk();
        $this->assertSame(1, $mentioned->notifications()->count());
        $body .= ' @['.$other->name.']('.$other->uuid.')';
        $this->putJson('/api/comments/'.$comment['uuid'], ['body' => $body])->assertOk()->assertJsonCount(3, 'data.mentions');
        $this->assertSame(1, $mentioned->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
        $this->getJson('/api/cards/'.$card->uuid)->assertOk()->assertJsonCount(3, 'data.comments.0.mentions');
        $this->getJson("/api/cards/{$card->uuid}/comments")->assertOk()->assertJsonCount(3, 'data.0.mentions');
    }

    public function test_mencoes_validam_destinatarios_e_mantem_texto_comum_sem_interpretar_html(): void
    {
        $actor = $this->actingAsUserWith();
        $eligible = $this->eligibleUser();
        $inactive = $this->eligibleUser();
        $inactive->update(['is_active' => false]);
        $noAccess = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $project = $this->makeProject($actor);
        $card = $project->cards()->create(['title' => 'Menções', 'board_column_id' => $this->column($project, 'Backlog')->id]);
        $url = "/api/cards/{$card->uuid}/comments";
        foreach ([$inactive->uuid, $noAccess->uuid, (string) Str::uuid()] as $uuid) {
            $this->postJson($url, ['body' => '@[Pessoa]('.$uuid.')'])->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->assertSame(0, $card->comments()->count());
        $this->postJson($url, ['body' => '<script>alert(1)</script> @nome user@example.com'])->assertCreated()
            ->assertJsonPath('data.body', '<script>alert(1)</script> @nome user@example.com')->assertJsonCount(0, 'data.mentions');
        $this->postJson($url, ['body' => '@['.$admin->name.']('.$admin->uuid.')'])->assertCreated();
        $users = $this->getJson('/api/projects/'.$project->uuid.'/mentionable-users')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$actor->uuid, $eligible->uuid, $admin->uuid], array_column($users, 'uuid'));
        $this->assertArrayNotHasKey('email', $users[0]);
        $this->assertArrayNotHasKey('id', $users[0]);
        $this->getJson('/api/projects/'.Str::uuid().'/mentionable-users')->assertNotFound();
        $this->actingAs($noAccess, 'api');
        $this->getJson('/api/projects/'.$project->uuid.'/mentionable-users')->assertForbidden();
    }

    public function test_busca_zero_e_data_local_na_virada_do_dia(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 01:30:00', 'UTC'));
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $column = $this->column($project, 'Backlog');
        $project->cards()->create(['title' => 'Versão 0', 'assignee_id' => $user->id,
            'board_column_id' => $column->id, 'due_date' => '2026-12-01']);
        $project->cards()->create(['title' => 'Outra tarefa', 'assignee_id' => $user->id,
            'board_column_id' => $column->id, 'due_date' => '2026-12-02']);
        $this->getJson('/api/my-tasks?search=0')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('today', '2026-12-01')->assertJsonPath('summary.all', 1)
            ->assertJsonPath('data.0.due_bucket', 'today');
    }

    public function test_edicao_com_mencao_invalida_preserva_comentario_e_tarefa_excluida_nao_aceita_edicao(): void
    {
        $actor = $this->actingAsUserWith();
        $person = $this->eligibleUser();
        $project = $this->makeProject($actor);
        $card = $project->cards()->create(['title' => 'Colaboração', 'board_column_id' => $this->column($project, 'Backlog')->id]);
        $body = '@['.$person->name.']('.$person->uuid.')';
        $comment = $this->postJson('/api/cards/'.$card->uuid.'/comments', ['body' => $body])->assertCreated()->json('data');
        $url = '/api/comments/'.$comment['uuid'];
        $this->putJson($url, ['body' => '@[Inválido]('.Str::uuid().')'])->assertUnprocessable();
        $this->assertSame($body, $card->comments()->first()->body);
        $this->assertSame(1, $card->comments()->first()->mentions()->count());
        $this->assertSame(1, $person->notifications()->count());
        $card->delete();
        $this->putJson($url, ['body' => 'Novo texto'])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame(1, $person->notifications()->count());
    }

    private function eligibleUser(): User
    {
        $user = User::factory()->create();
        $user->modules()->sync(Module::where('slug', 'tasks')->pluck('id'));
        return $user;
    }
}
