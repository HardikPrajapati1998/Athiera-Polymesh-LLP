<?php

namespace App\Modules\HRMS\Console;

use App\Modules\HRMS\Access\HrmsPermissionRegistry;
use Illuminate\Console\Command;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Throwable;

class GenerateDocsCommand extends Command
{
    protected $signature = 'hrms:docs {--path=docs/hrms : Output directory, relative to the project root}';

    protected $description = 'Generate the HRMS Postman collection, API reference and database reference from the live routes and schema.';

    public function handle(): int
    {
        $directory = base_path($this->option('path'));
        File::ensureDirectoryExists($directory);
        $endpoints = $this->endpoints();

        File::put($directory.'/postman_collection.json', json_encode($this->postman($endpoints), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        File::put($directory.'/API.md', $this->apiMarkdown($endpoints));
        File::put($directory.'/DATABASE.md', $this->databaseMarkdown());
        $this->info(count($endpoints).' endpoints documented in '.$directory);

        return self::SUCCESS;
    }

    /**
     * @return list<array{method: string, uri: string, name: string, group: string, action: string, fields: array<string, string>, body: array<string, mixed>}>
     */
    private function endpoints(): array
    {
        $endpoints = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/v1/hrms')) {
                continue;
            }

            $rules = $this->rules($route);
            $method = collect($route->methods())->first(fn (string $verb): bool => ! in_array($verb, ['HEAD', 'OPTIONS'], true));
            $relative = trim(Str::after($route->uri(), 'api/v1/hrms'), '/');
            $endpoints[] = [
                'method' => $method,
                'uri' => $relative,
                'name' => (string) $route->getName(),
                'group' => Str::before($relative.'/', '/') ?: 'root',
                'action' => class_basename($route->getActionName()),
                'fields' => array_map(fn ($rule): string => is_array($rule) ? implode('|', array_map(fn ($part): string => is_object($part) ? class_basename($part) : (string) $part, $rule)) : (string) $rule, $rules),
                'body' => $this->sampleBody($rules),
            ];
        }

        usort($endpoints, fn (array $a, array $b): int => [$a['group'], $a['uri'], $a['method']] <=> [$b['group'], $b['uri'], $b['method']]);

        return $endpoints;
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Route $route): array
    {
        $uses = $route->getActionName();

        if (! str_contains($uses, '@')) {
            return [];
        }

        [$class, $action] = explode('@', $uses);

        try {
            foreach ((new ReflectionMethod($class, $action))->getParameters() as $parameter) {
                $type = $parameter->getType()?->getName();

                if ($type !== null && is_subclass_of($type, FormRequest::class)) {
                    return (new $type)->rules();
                }
            }
        } catch (Throwable) {
            return [];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function sampleBody(array $rules): array
    {
        $body = [];

        foreach ($rules as $field => $rule) {
            if (str_contains($field, '.') || str_contains($field, '*')) {
                continue;
            }

            $text = is_array($rule) ? implode('|', array_map(fn ($part): string => is_string($part) ? $part : '', $rule)) : (string) $rule;
            $body[$field] = match (true) {
                str_contains($text, 'array') => [],
                str_contains($text, 'boolean') => false,
                str_contains($text, 'integer') || str_contains($text, 'numeric') => 1,
                str_contains($text, 'date') => now()->toDateString(),
                str_contains($text, 'email') => 'name@example.com',
                default => 'string',
            };
        }

        return $body;
    }

    /**
     * @param  list<array<string, mixed>>  $endpoints
     * @return array<string, mixed>
     */
    private function postman(array $endpoints): array
    {
        $folders = [];

        foreach ($endpoints as $endpoint) {
            $path = array_map(fn (string $segment): string => preg_match('/^\{(\w+)\??\}$/', $segment, $match) ? ':'.$match[1] : $segment, explode('/', $endpoint['uri']));
            $hasBody = in_array($endpoint['method'], ['POST', 'PUT', 'PATCH'], true) && $endpoint['body'] !== [];
            $item = [
                'name' => $endpoint['method'].' /'.$endpoint['uri'],
                'request' => [
                    'method' => $endpoint['method'],
                    'header' => [['key' => 'Accept', 'value' => 'application/json'], ...($hasBody ? [['key' => 'Content-Type', 'value' => 'application/json']] : [])],
                    'url' => [
                        'raw' => '{{base_url}}/api/v1/hrms/'.implode('/', $path),
                        'host' => ['{{base_url}}'],
                        'path' => ['api', 'v1', 'hrms', ...$path],
                        'variable' => collect($path)->filter(fn (string $part): bool => str_starts_with($part, ':'))->map(fn (string $part): array => ['key' => substr($part, 1), 'value' => '1'])->values()->all(),
                    ],
                    ...($hasBody ? ['body' => ['mode' => 'raw', 'raw' => json_encode($endpoint['body'], JSON_PRETTY_PRINT), 'options' => ['raw' => ['language' => 'json']]]] : []),
                ],
            ];
            $folders[$endpoint['group']][] = $item;
        }

        return [
            'info' => ['name' => 'Athiera ERP - HRMS API', 'description' => 'Generated by php artisan hrms:docs. Set base_url and token (a Sanctum bearer token from POST /api/v1/auth/login).', 'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'],
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
            'variable' => [['key' => 'base_url', 'value' => 'http://localhost'], ['key' => 'token', 'value' => '']],
            'item' => collect($folders)->map(fn (array $items, string $name): array => ['name' => $name, 'item' => $items])->values()->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $endpoints
     */
    private function apiMarkdown(array $endpoints): string
    {
        $md = "# HRMS API reference\n\nGenerated by `php artisan hrms:docs`. Base path: `/api/v1/hrms`.\n\n";
        $md .= "## Conventions\n\n";
        $md .= "- **Authentication:** `Authorization: Bearer <token>` (Laravel Sanctum). Every endpoint requires a signed-in, active user.\n";
        $md .= "- **Authorisation:** enforced server-side by policies using permission codes `hrms.{resource}.{action}`, plus data scope (company, branch, department, own record, direct reports). A missing permission returns `403`.\n";
        $md .= "- **Success shape:** `{ \"data\": ... }`; lists add `links` and `meta` (pagination). Use `page` and `per_page` (max 100); most lists also accept `search`, `status` and resource-specific filters.\n";
        $md .= "- **Validation errors:** HTTP `422` with `{ \"message\": ..., \"errors\": { \"field\": [\"...\"] } }`.\n";
        $md .= "- **Other errors:** `401` unauthenticated, `403` forbidden, `404` not found or outside your data scope, `409`/`422` for workflow-state conflicts.\n";
        $md .= "- **Exports:** reports support `/reports/{key}/export?format=csv|xlsx`. Documents and payslips download as files.\n\n";
        $md .= "## Endpoints\n";
        $group = null;

        foreach ($endpoints as $endpoint) {
            if ($endpoint['group'] !== $group) {
                $group = $endpoint['group'];
                $md .= "\n### {$group}\n\n";
            }

            $md .= "- `{$endpoint['method']} /{$endpoint['uri']}` ({$endpoint['action']})\n";

            if ($endpoint['fields'] !== []) {
                $md .= '  - Body: '.collect($endpoint['fields'])->filter(fn ($rule, $field): bool => ! str_contains($field, '*'))->map(fn (string $rule, string $field): string => "`{$field}` ({$rule})")->implode(', ')."\n";
            }
        }

        $md .= "\n## Permission codes\n\n";

        foreach (collect(HrmsPermissionRegistry::permissions())->groupBy('sub_module') as $subModule => $permissions) {
            $md .= "- **{$subModule}:** ".$permissions->keys()->map(fn (string $code): string => "`{$code}`")->implode(', ')."\n";
        }

        return $md;
    }

    private function databaseMarkdown(): string
    {
        $md = "# HRMS database reference\n\nGenerated by `php artisan hrms:docs` from the live schema. All tables use the `hrms_` prefix.\n";

        foreach (collect(Schema::getTables())->pluck('name')->filter(fn (string $name): bool => str_starts_with($name, 'hrms_'))->sort() as $table) {
            $foreign = collect(Schema::getForeignKeys($table))->mapWithKeys(fn (array $key): array => [$key['columns'][0] => $key['foreign_table'].'.'.$key['foreign_columns'][0]]);
            $unique = collect(Schema::getIndexes($table))->where('unique', true)->map(fn (array $index): string => implode('+', $index['columns']))->implode(', ');
            $md .= "\n## {$table}\n\n| Column | Type | Null | References |\n|---|---|---|---|\n";

            foreach (Schema::getColumns($table) as $column) {
                $md .= "| {$column['name']} | {$column['type']} | ".($column['nullable'] ? 'yes' : 'no').' | '.($foreign[$column['name']] ?? '').' |'."\n";
            }

            if ($unique !== '') {
                $md .= "\nUnique: {$unique}\n";
            }
        }

        return $md;
    }
}
