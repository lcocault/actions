<?php

declare(strict_types=1);

namespace Actions\Tests\Http;

/** Limite globale du lot vérifiée sans dépendre de PostgreSQL. */
final class ReservedSlotBatchTest extends HttpTestCase
{
    public function testOversizeBatchIsRejectedByRestAndMcp(): void
    {
        $items = array_fill(0, 101, [
            'source' => 'gmail',
            'external_id' => 'event',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ]);
        $body = json_encode(['items' => $items], JSON_THROW_ON_ERROR);

        $rest = $this->call('POST', '/api/v1/reserved-slots/import', [], $body);
        self::assertSame(422, $rest->status);
        self::assertSame('batch_too_large', $this->decode($rest)['error']['code']);
        self::assertSame(100, $this->decode($rest)['error']['details']['max_items']);

        $message = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'import_reserved_slots', 'arguments' => ['items' => $items]],
        ];
        $response = $this->mcp($message);
        self::assertSame(200, $response->status);
        $toolResult = $this->decode($response)['result'];
        self::assertTrue($toolResult['isError']);
        $error = json_decode($toolResult['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR)['error'];
        self::assertSame('batch_too_large', $error['code']);
        self::assertSame(100, $error['details']['max_items']);
    }

    public function testInvalidItemsAreReturnedIndividuallyWithoutDatabaseAccess(): void
    {
        $items = [null, ['source' => 'gmail', 'external_id' => 'x', 'title' => ' ', 'starts_at' => '2026-01-01T10:00:00Z', 'ends_at' => '2026-01-01T11:00:00Z', 'category' => 'Perso']];
        $response = $this->mcp([
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => ['name' => 'import_reserved_slots', 'arguments' => ['items' => $items]],
        ]);
        self::assertSame(200, $response->status);
        $result = $this->decode($response)['result'];
        self::assertFalse($result['isError']);
        $itemsResult = json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR);
        self::assertSame(['rejected', 'rejected'], array_column($itemsResult, 'result'));
        self::assertSame([0, 1], array_column($itemsResult, 'index'));
        self::assertSame('item_invalid', $itemsResult[0]['error']['code']);
        self::assertSame('title_blank', $itemsResult[1]['error']['code']);
    }

    public function testBatchRequiresAJsonArrayRatherThanAnObjectWithNumericKeys(): void
    {
        $slot = [
            'source' => 'gmail',
            'external_id' => 'event',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ];
        $restBody = json_encode((object) ['items' => (object) ['0' => $slot]], JSON_THROW_ON_ERROR);
        $rest = $this->call('POST', '/api/v1/reserved-slots/import', [], $restBody);
        self::assertSame(422, $rest->status);
        self::assertSame('batch_invalid', $this->decode($rest)['error']['code']);

        $mcp = $this->mcp([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'import_reserved_slots', 'arguments' => ['items' => (object) ['0' => $slot]]],
        ]);
        self::assertSame(200, $mcp->status);
        $result = $this->decode($mcp)['result'];
        self::assertTrue($result['isError']);
        $error = json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR)['error'];
        self::assertSame('batch_invalid', $error['code']);
    }
}
