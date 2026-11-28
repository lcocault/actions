<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Bootstrap;
use Actions\Http\Request;
use Actions\Tests\Support\TestCredentials;

/** Contrats REST et MCP des créneaux réservés sur PostgreSQL. */
final class ReservedSlotsApiTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
    }

    public function testRestUpsertListAndDelete(): void
    {
        $created = $this->rest('PUT', '/api/v1/reserved-slots', $this->slot());
        self::assertSame(201, $created->status, $created->body);
        $createdBody = $this->json($created);
        self::assertSame('created', $createdBody['result']);
        self::assertSame([], $createdBody['conflicts']);
        self::assertSame('event-1', $createdBody['slot']['external_id']);

        $updated = $this->rest('PUT', '/api/v1/reserved-slots', $this->slot(['title' => 'Titre corrigé']));
        self::assertSame(200, $updated->status, $updated->body);
        self::assertSame('updated', $this->json($updated)['result']);

        $list = $this->rest('GET', '/api/v1/reserved-slots', null, [
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ]);
        self::assertSame(['event-1'], array_column($this->json($list)['items'], 'external_id'));

        $deleted = $this->rest('DELETE', '/api/v1/reserved-slots/gmail/event-1');
        self::assertSame(204, $deleted->status);
        $missing = $this->rest('DELETE', '/api/v1/reserved-slots/gmail/event-1');
        self::assertSame(404, $missing->status);
        self::assertSame('reserved_slot_not_found', $this->json($missing)['error']['code']);
    }

    public function testBatchKeepsValidItemsAndRejectsOversizeGlobally(): void
    {
        $items = [
            $this->slot(),
            $this->slot(['external_id' => 'invalid', 'category' => 'Pro']),
            $this->slot(['source' => 'outlook', 'external_id' => 'work', 'category' => 'Pro']),
        ];
        $response = $this->rest('POST', '/api/v1/reserved-slots/import', ['items' => $items]);
        self::assertSame(200, $response->status, $response->body);
        $results = $this->json($response)['results'];
        self::assertSame(['created', 'rejected', 'created'], array_column($results, 'result'));
        self::assertSame([0, 1, 2], array_column($results, 'index'));
        self::assertSame('source_category_mismatch', $results[1]['error']['code']);
        self::assertSame(2, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());

        $tooLarge = $this->rest('POST', '/api/v1/reserved-slots/import', ['items' => array_fill(0, 101, $this->slot())]);
        self::assertSame(422, $tooLarge->status);
        self::assertSame('batch_too_large', $this->json($tooLarge)['error']['code']);
        self::assertSame(100, $this->json($tooLarge)['error']['details']['max_items']);
        self::assertSame(2, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());
    }

    public function testMcpListsSchemasAndSupportsBatchAndPeriodRead(): void
    {
        $tools = $this->mcp('tools/list')['result']['tools'];
        self::assertSame(
            ['upsert_reserved_slot', 'import_reserved_slots', 'delete_reserved_slot', 'list_reserved_slots'],
            array_values(array_intersect(
                ['upsert_reserved_slot', 'import_reserved_slots', 'delete_reserved_slot', 'list_reserved_slots'],
                array_column($tools, 'name'),
            )),
        );
        $byName = [];
        foreach ($tools as $tool) {
            $byName[$tool['name']] = $tool;
        }
        self::assertSame(100, $byName['import_reserved_slots']['inputSchema']['properties']['items']['maxItems']);
        self::assertContains('100', $byName['import_reserved_slots']['description']);
        self::assertSame(['items'], $byName['import_reserved_slots']['inputSchema']['required']);

        $single = $this->tool('upsert_reserved_slot', $this->slot(['external_id' => 'mcp-single']));
        self::assertFalse($single['isError']);
        self::assertSame('created', $single['value']['result']);
        $updated = $this->tool('upsert_reserved_slot', $this->slot(['external_id' => 'mcp-single', 'title' => 'Updated']));
        self::assertFalse($updated['isError']);
        self::assertSame('updated', $updated['value']['result']);

        $imported = $this->tool('import_reserved_slots', ['items' => [
            $this->slot(),
            $this->slot(['external_id' => 'bad', 'title' => ' ']),
        ]]);
        self::assertFalse($imported['isError']);
        $results = $imported['value'];
        self::assertSame(['created', 'rejected'], array_column($results, 'result'));
        self::assertSame([], $results[0]['conflicts']);

        $listed = $this->tool('list_reserved_slots', [
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
        ]);
        self::assertSame(['mcp-single', 'event-1'], array_column($listed['value']['items'], 'external_id'));

        $deleted = $this->tool('delete_reserved_slot', ['source' => 'gmail', 'external_id' => 'mcp-single']);
        self::assertFalse($deleted['isError']);
        self::assertSame(['deleted' => true], $deleted['value']);
        $missing = $this->tool('delete_reserved_slot', ['source' => 'gmail', 'external_id' => 'mcp-single']);
        self::assertTrue($missing['isError']);
        self::assertSame('reserved_slot_not_found', $missing['value']['error']['code']);
    }

    private function rest(string $method, string $path, ?array $body = null, array $query = []): \Actions\Http\Response
    {
        $request = new Request(
            $method,
            $path,
            TestCredentials::authenticatedHeaders(),
            $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR),
            $query,
        );

        return Bootstrap::kernel($this->config)->handle($request);
    }

    private function mcp(string $method, array $params = []): array
    {
        $response = Bootstrap::kernel($this->config)->handle(new Request(
            'POST',
            '/mcp',
            TestCredentials::authenticatedHeaders(['content-type' => 'application/json']),
            json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params === [] ? new \stdClass() : $params], JSON_THROW_ON_ERROR),
        ));
        self::assertSame(200, $response->status, $response->body);

        return json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $arguments
     *  @return array{isError:bool,value:array<string,mixed>|list<array<string,mixed>>}
     */
    private function tool(string $name, array $arguments): array
    {
        $response = $this->mcp('tools/call', ['name' => $name, 'arguments' => $arguments]);
        $result = $response['result'];

        return [
            'isError' => $result['isError'],
            'value' => json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR),
        ];
    }

    /** @param array<string,mixed> $overrides
     *  @return array<string,mixed>
     */
    private function slot(array $overrides = []): array
    {
        return $overrides + [
            'source' => 'gmail',
            'external_id' => 'event-1',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ];
    }

    /** @return array<string,mixed> */
    private function json(\Actions\Http\Response $response): array
    {
        return json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
    }
}
