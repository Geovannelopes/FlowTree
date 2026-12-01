<?php

namespace Tests\Feature;

use App\Events\Project\CardChanged;
use App\Models\Card;
use App\Models\Flag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BoardProductivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_lote_aplica_campos_reindexa_celulas_e_emite_eventos(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $from = $this->column($project, 'Backlog');
        $to = $this->column($project, 'Pendente');
        $a = $project->cards()->create(['title' => 'A', 'board_column_id' => $from->id, 'position' => 0]);
        $b = $project->cards()->create(['title' => 'B', 'board_column_id' => $from->id, 'position' => 1]);
        $c = $project->cards()->create(['title' => 'C', 'board_column_id' => $from->id, 'position' => 2]);
        $other = User::factory()->create();
        Event::fake([CardChanged::class]);
        $this->patchJson("/api/projects/{$project->uuid}/cards/bulk", ['card_uuids' => [$a->uuid, $b->uuid], 'changes' => [
            'board_column_uuid' => $to->uuid, 'priority' => 'high', 'assignee_uuid' => $other->uuid,
        ]])->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.priority', 'high');
        $this->assertSame(0, $c->fresh()->position);
        $this->assertSame(0, $a->fresh()->position);
        $this->assertSame(1, $b->fresh()->position);
        $this->assertSame($to->id, $b->fresh()->board_column_id);
        $this->assertCount(1, $a->fresh()->movements);
        $this->assertSame(2, $other->notifications()->count());
        Event::assertDispatchedTimes(CardChanged::class, 2);
    }

    public function test_lote_reverte_tudo_sem_notificar_quando_wip_estoura(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $from = $this->column($project, 'Backlog');
        $to = $this->column($project, 'Pendente');
        $to->update(['wip_limit' => 1]);
        $a = $project->cards()->create(['title' => 'A', 'board_column_id' => $from->id, 'position' => 0]);
        $b = $project->cards()->create(['title' => 'B', 'board_column_id' => $from->id, 'position' => 1]);
        $other = User::factory()->create();
        Event::fake([CardChanged::class]);
        Notification::fake();
        $this->patchJson("/api/projects/{$project->uuid}/cards/bulk", ['card_uuids' => [$a->uuid, $b->uuid], 'changes' => [
            'board_column_uuid' => $to->uuid, 'priority' => 'high', 'assignee_uuid' => $other->uuid,
        ]])->assertUnprocessable();
        $this->assertSame($from->id, $a->fresh()->board_column_id);
        $this->assertSame('medium', $a->fresh()->priority);
        $this->assertNull($a->fresh()->assignee_id);
        $this->assertSame(1, $b->fresh()->position);
        $this->assertCount(0, $a->fresh()->movements);
        Event::assertNotDispatched(CardChanged::class);
        Notification::assertNothingSent();
    }

    public function test_lote_rejeita_tarefa_e_coluna_de_outro_projeto_sem_alterar(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $other = $this->makeProject($user, 'Outro');
        $column = $this->column($project, 'Backlog');
        $foreignColumn = $this->column($other, 'Backlog');
        $a = $project->cards()->create(['title' => 'A', 'board_column_id' => $column->id]);
        $b = $other->cards()->create(['title' => 'B', 'board_column_id' => $foreignColumn->id]);
        $this->patchJson("/api/projects/{$project->uuid}/cards/bulk", ['card_uuids' => [$a->uuid, $b->uuid], 'changes' => ['priority' => 'high']])
            ->assertUnprocessable()->assertJsonValidationErrors('card_uuids');
        $this->patchJson("/api/projects/{$project->uuid}/cards/bulk", ['card_uuids' => [$a->uuid], 'changes' => ['board_column_uuid' => $foreignColumn->uuid]])
            ->assertUnprocessable()->assertJsonValidationErrors('board_column_uuid');
        $this->assertSame('medium', $a->fresh()->priority);
    }

    public function test_lote_desatribui_sem_disparar_wip_da_mesma_coluna_e_valida_selecao(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $column = $this->column($project, 'Backlog');
        $column->update(['wip_limit' => 1]);
        $a = $project->cards()->create(['title' => 'A', 'board_column_id' => $column->id, 'assignee_id' => $user->id]);
        $url = "/api/projects/{$project->uuid}/cards/bulk";
        $this->patchJson($url, ['card_uuids' => [$a->uuid], 'changes' => ['assignee_uuid' => null, 'board_column_uuid' => $column->uuid]])->assertOk();
        $this->assertNull($a->fresh()->assignee_id);
        $this->patchJson($url, ['card_uuids' => [$a->uuid, $a->uuid], 'changes' => ['priority' => 'high']])->assertUnprocessable();
        $this->patchJson($url, ['card_uuids' => [], 'changes' => ['priority' => 'high']])->assertUnprocessable();
        $this->patchJson($url, ['card_uuids' => ['item' => $a->uuid], 'changes' => ['priority' => 'high']])->assertUnprocessable();
        $this->patchJson($url, ['card_uuids' => [$a->uuid], 'changes' => ['title' => 'Não permitido']])->assertUnprocessable();
        $this->patchJson($url, ['card_uuids' => [$a->uuid], 'changes' => []])->assertUnprocessable();
    }

    public function test_duplicacao_copia_campos_mas_nao_comentarios_anexos_ou_historico(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $column = $this->column($project, 'Pendente');
        $sprint = $project->sprints()->create(['name' => 'Ativa', 'status' => 'active']);
        $source = $project->cards()->create(['title' => str_repeat('á', 255), 'description' => 'Descrição', 'board_column_id' => $column->id, 'sprint_id' => $sprint->id, 'assignee_id' => $user->id, 'priority' => 'urgent', 'due_date' => '2030-01-01']);
        $flag = Flag::create(['name' => 'Bug', 'slug' => 'bug', 'color' => '#ef4444']);
        $source->flags()->attach($flag);
        $source->comments()->create(['user_id' => $user->id, 'body' => 'Comentário original']);
        $source->movements()->create(['to_column_id' => $column->id, 'user_id' => $user->id, 'created_at' => now()->subDays(5)]);
        $response = $this->postJson("/api/cards/{$source->uuid}/duplicate")->assertCreated()
            ->assertJsonPath('data.description', 'Descrição')->assertJsonPath('data.priority', 'urgent')
            ->assertJsonPath('data.sprint_uuid', $sprint->uuid)->assertJsonPath('data.assignee.uuid', $user->uuid)
            ->assertJsonPath('data.due_date', '2030-01-01')->assertJsonPath('data.flags.0.uuid', $flag->uuid)
            ->assertJsonPath('data.comments_count', 0)->assertJsonPath('data.attachments_count', 0);
        $copy = Card::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assertNotSame($source->uuid, $copy->uuid);
        $this->assertLessThanOrEqual(255, mb_strlen($copy->title));
        $this->assertStringEndsWith(' (cópia)', $copy->title);
        $this->assertSame(1, $copy->position);
        $this->assertCount(1, $copy->movements);
        $this->assertNull($copy->movements->first()->from_column_id);
    }

    public function test_duplicacao_reabre_concluida_no_backlog_e_respeita_wip(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $first = $this->column($project, 'Backlog');
        $done = $this->column($project, 'Concluído');
        $sprint = $project->sprints()->create(['name' => 'Encerrada', 'status' => 'completed']);
        $source = $project->cards()->create(['title' => 'Pronto', 'board_column_id' => $done->id, 'sprint_id' => $sprint->id, 'completed_at' => now()]);
        $this->postJson("/api/cards/{$source->uuid}/duplicate")->assertCreated()
            ->assertJsonPath('data.board_column_uuid', $first->uuid)->assertJsonPath('data.sprint_uuid', null)->assertJsonPath('data.completed_at', null);
        $first->update(['wip_limit' => 1]);
        $this->postJson("/api/cards/{$source->uuid}/duplicate")->assertUnprocessable();
        $this->assertSame(2, $project->cards()->count());
    }

    private function settings(): array
    {
        return ['view' => 'table', 'filters' => ['search' => '', 'assignee' => '', 'priority' => '', 'flag' => '', 'column' => ''], 'sort' => 'position', 'scope' => 'all', 'groupBy' => 'assignee', 'visibleFields' => ['status', 'priority']];
    }

    public function test_visualizacao_persiste_todas_opcoes_normaliza_filtros_e_permite_crud(): void
    {
        $user = $this->actingAsUserWith();
        $project = $this->makeProject($user);
        $url = "/api/projects/{$project->uuid}/views";
        $uuid = $this->postJson($url, ['name' => ' Minha visão ', 'settings' => $this->settings()])->assertCreated()
            ->assertJsonPath('data.name', 'Minha visão')->assertJsonPath('data.settings.filters.search', '')->json('data.uuid');
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.settings.groupBy', 'assignee');
        $settings = [...$this->settings(), 'view' => 'kanban', 'visibleFields' => []];
        $this->putJson("$url/$uuid", ['name' => 'Outra', 'settings' => $settings])->assertOk()->assertJsonPath('data.settings.visibleFields', []);
        $this->deleteJson("$url/$uuid")->assertNoContent();
        $this->getJson($url)->assertJsonCount(0, 'data');
    }

    public function test_visualizacao_isolada_por_usuario_e_projeto_inclusive_admin(): void
    {
        $owner = $this->actingAsUserWith();
        $project = $this->makeProject($owner);
        $otherProject = $this->makeProject($owner, 'Outro');
        $url = "/api/projects/{$project->uuid}/views";
        $body = ['name' => 'Privada', 'settings' => $this->settings()];
        $uuid = $this->postJson($url, $body)->assertCreated()->json('data.uuid');
        $this->putJson("/api/projects/{$otherProject->uuid}/views/$uuid", $body)->assertNotFound();
        $this->actingAsUserWith(['tasks'], ['is_admin' => true]);
        $this->getJson($url)->assertJsonCount(0, 'data');
        $this->putJson("$url/$uuid", $body)->assertNotFound();
        $this->deleteJson("$url/$uuid")->assertNotFound();
        $this->assertDatabaseCount('board_views', 1);
    }

    public function test_novas_rotas_exigem_modulo_e_rejeitam_settings_invalidos(): void
    {
        $owner = $this->actingAsUserWith();
        $project = $this->makeProject($owner);
        $url = "/api/projects/{$project->uuid}/views";
        $this->postJson($url, ['name' => '   ', 'settings' => $this->settings()])->assertUnprocessable();
        $this->postJson($url, ['name' => 'X', 'settings' => [...$this->settings(), 'view' => 'metrics']])->assertUnprocessable();
        $this->postJson($url, ['name' => 'X', 'settings' => [...$this->settings(), 'unknown' => true]])->assertUnprocessable();
        $this->postJson($url, ['name' => 'X', 'settings' => [...$this->settings(), 'visibleFields' => ['field' => 'status']]])->assertUnprocessable()->assertJsonValidationErrors('settings.visibleFields');
        $card = $project->cards()->create(['title' => 'X', 'board_column_id' => $this->column($project, 'Backlog')->id]);
        $this->actingAsUserWith([]);
        $this->getJson($url)->assertForbidden();
        $this->postJson("/api/cards/{$card->uuid}/duplicate")->assertForbidden();
        $this->patchJson("/api/projects/{$project->uuid}/cards/bulk", ['card_uuids' => [$card->uuid], 'changes' => ['priority' => 'high']])->assertForbidden();
    }
}
