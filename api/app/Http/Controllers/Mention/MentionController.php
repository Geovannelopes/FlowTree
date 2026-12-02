<?php

namespace App\Http\Controllers\Mention;

use App\Http\Controllers\Controller;
use App\Services\Mention\MentionService;
use Illuminate\Http\JsonResponse;

class MentionController extends Controller
{
    public function __construct(private MentionService $service) {}
    public function index(string $projectUuid): JsonResponse { return $this->service->list($projectUuid); }
}
