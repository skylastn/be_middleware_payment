<?php

namespace App\Services\System;

use App\Enums\ProjectSlug;
use App\Http\Helper\PaginationHelper;
use App\Interface\RedisServiceInterface;
use App\Model\Entity\Project;
use App\Model\Response\Project\ProjectLogResource;
use App\Repository\System\ProjectRepository;
use Exception;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProjectService
{
    public function __construct(
        private ProjectRepository $projects,
        private RedisServiceInterface $redisService,
    ) {}

    public function checkKey(): Project
    {
        $token = request()->header('Token');
        if (! $token) {
            throw new Exception('Unauthorized');
        }

        $project = $this->projects->findByToken($token);
        if (! isset($project)) {
            throw new Exception('Unauthorized');
        }

        return $project;
    }

    public function getListProject(Request $request, ?array $allowedIds = null): LengthAwarePaginator
    {
        $search = $request->query('search');
        $slug = $request->query('slug');
        $perPage = PaginationHelper::perPage($request);

        return $this->projects->latestPaginated($perPage, $search, $slug, $allowedIds);
    }

    public function getProjectById(int|string $id): ?Project
    {
        return $this->projects->find($id);
    }

    public function getByType(string $type): ?Project
    {
        return $this->projects->findByType($type);
    }

    public function firstOrCreate(array $attributes, array $values = []): Project
    {
        return $this->projects->firstOrCreate($attributes, $values);
    }

    public function create(Request $request): Project
    {
        $payload = $this->payload($request);

        $data['name'] = $payload['name'];
        $data['type'] = $payload['type'];
        $data['slug'] = ProjectSlug::fromName($payload['slug']);
        $data['callback'] = $payload['callback'];
        $data = [...$data, ...$this->generateCredentials()];
        /** @var Project $project */
        $project = $this->projects->create($data);

        return $project;
    }

    /**
     * Fresh merchant credentials. Never hardcode these: the token in `value`
     * authenticates every merchant API call, so a constant would be a public key.
     *
     * @return array{key: string, secure: string, value: string}
     */
    public function generateCredentials(): array
    {
        return [
            'key' => Str::random(10),
            'secure' => Str::random(20),
            'value' => Str::random(60),
        ];
    }

    public function createWithLog(Request $request): Project
    {
        $project = $this->create($request);
        $this->createLogTable($project);

        return $project;
    }

    /**
     * @return array{checked: int, created: int, existing: int, tables: array<int, string>}
     */
    public function syncMissingLogTables(): array
    {
        $checked = 0;
        $createdTables = [];

        Project::query()
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($projects) use (&$checked, &$createdTables): void {
                foreach ($projects as $project) {
                    $checked++;
                    $tableName = $this->logTableName($project);

                    if ($this->createLogTable($project)) {
                        $createdTables[] = $tableName;
                    }
                }
            });

        return [
            'checked' => $checked,
            'created' => count($createdTables),
            'existing' => $checked - count($createdTables),
            'tables' => $createdTables,
        ];
    }

    public function update(Request $request, int|string $id): Project
    {
        $payload = $this->payload($request);
        $project = Project::findOrFailCustom($id);
        $oldValue = $project->getValue();

        $project->setName($payload['name']);
        $project->setType($payload['type']);
        $project->setSlug(ProjectSlug::fromName($payload['slug']));
        $project->setCallback($payload['callback']);

        $updated = $this->projects->update($project, [
            'name' => $payload['name'],
            'type' => $payload['type'],
            'slug' => ProjectSlug::fromName($payload['slug']),
            'callback' => $payload['callback'],
        ]);

        if ($oldValue) {
            $this->forgetProjectTokenCache($oldValue);
        }

        return $updated;
    }

    public function getProjectLogs(int|string $id, Request $request): LengthAwarePaginator
    {
        $project = Project::findOrFailCustom($id);
        $search = $request->query('search');
        $key = $request->query('key');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $perPage = PaginationHelper::perPage($request, 20);

        $paginator = $this->projects->getProjectLogs($project->id, $perPage, $search, $key, $dateFrom, $dateTo);

        return $paginator->through(fn ($item) => (new ProjectLogResource($item))->toArray(request()));
    }

    public function getProjectLogKeys(int|string $id): array
    {
        $project = Project::findOrFailCustom($id);

        return $this->projects->getDistinctLogKeys($project->id);
    }

    public function clearProjectLogs(int|string $id): bool
    {
        $project = Project::findOrFailCustom($id);

        return $this->projects->clearProjectLogs($project->id);
    }

    public function delete(int|string $id): Project
    {
        $project = Project::findOrFailCustom($id);
        $this->projects->delete($project);

        if ($project->getValue()) {
            $this->forgetProjectTokenCache($project->getValue());
        }

        return $project;
    }

    private function createLogTable(Project $project): bool
    {
        $tableName = $this->logTableName($project);
        if (Schema::hasTable($tableName)) {
            return false;
        }

        Schema::create($tableName, function (Blueprint $table): void {
            $table->increments('id');
            $table->string('key');
            $table->text('value');
            $table->text('ip');
            $table->timestamps();
        });

        return true;
    }

    private function logTableName(Project $project): string
    {
        return 'z__log__'.$project->id;
    }

    /**
     * @return array{name: string, type: string, slug: string, callback: string}
     */
    private function payload(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'type' => ['required', 'string'],
            'slug' => ['required', 'string'],
            'callback' => ['required', 'string'],
        ]);

        if (! ProjectSlug::tryFrom($data['slug'])) {
            throw ValidationException::withMessages([
                'slug' => 'Slug must be one of: '.implode(', ', array_map(fn (ProjectSlug $slug): string => $slug->value, ProjectSlug::cases())).'.',
            ]);
        }

        return $data;
    }

    /**
     * AuthenticateProjectToken caches the token in Redis directly, so clearing
     * only the default cache store would leave a rotated token alive for up to
     * an hour.
     */
    private function forgetProjectTokenCache(?string $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $key = 'project:token:'.hash('sha256', $value);

        $this->redisService->del($key);
        Cache::forget($key);
    }
}
