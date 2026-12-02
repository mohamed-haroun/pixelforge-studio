<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\PixelforgeEvent;
use App\Models\User;
use App\Services\Pixelforge\GenerationService;
use App\Services\Pixelforge\Pricing;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GenerationFlowTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.pixelforge.key' => 'pf_test',
            'services.pixelforge.webhook_secret' => self::SECRET,
            'services.pixelforge.base_url' => 'https://pixelforge.test/v1',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'pixelforge.test/v1/pricing' => Http::response($this->pricingDocument()),
            'pixelforge.test/v1/generations' => Http::response($this->generationObject(['status' => 'queued']), 202),
            'pixelforge.test/v1/generations/*' => Http::response($this->generationObject(['status' => 'processing'])),
        ]);
    }

    public function test_a_finished_generation_is_charged_the_exact_cost_plus_markup(): void
    {
        $user = $this->userWithCredit('5.00');
        $generation = $this->submit($user);

        $this->assertSame(Generation::QUEUED, $generation->status);
        // Worst case is reserved up front.
        $this->assertSame(-$generation->max_charge_nano, $user->fresh()->credit_balance_nano - Money::fromUsdString('5.00'));

        $this->deliver('generation.succeeded', $this->generationObject([
            'status' => 'succeeded',
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 0,
                'output_tokens' => 280,
                'reasoning_tokens' => 250,
                'total_tokens' => 542,
            ],
        ]));

        $generation->refresh();

        // 12 * $5/1M + 280 * $40/1M + 250 * $12.50/1M = 0.00006 + 0.0112 + 0.003125
        $this->assertSame(14_385_000, $generation->provider_cost_nano);
        $this->assertSame(17_981_250, $generation->charged_nano);
        $this->assertSame(17_981_250, $generation->charged_nano);
        $this->assertSame(Money::fromUsdString('5.00') - 17_981_250, $user->fresh()->credit_balance_nano);
        $this->assertSame(0, $generation->reserved_nano);
    }

    public function test_a_duplicate_webhook_never_charges_twice(): void
    {
        $user = $this->userWithCredit('5.00');
        $this->submit($user);

        $object = $this->generationObject([
            'status' => 'succeeded',
            'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 0, 'output_tokens' => 280, 'reasoning_tokens' => 250],
        ]);

        $this->deliver('generation.succeeded', $object, 'evt_same');
        $balanceAfterFirst = $user->fresh()->credit_balance_nano;

        $this->deliver('generation.succeeded', $object, 'evt_same');

        $this->assertSame($balanceAfterFirst, $user->fresh()->credit_balance_nano);
        $this->assertSame(1, PixelforgeEvent::count());
        $this->assertSame(1, $user->ledgerEntries()->where('type', 'charge')->count());
    }

    public function test_out_of_order_events_never_move_a_generation_backwards(): void
    {
        $user = $this->userWithCredit('5.00');
        $generation = $this->submit($user);

        $this->deliver('generation.succeeded', $this->generationObject([
            'status' => 'succeeded',
            'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 0, 'output_tokens' => 280, 'reasoning_tokens' => 250],
        ]), 'evt_succeeded');

        $this->deliver('generation.processing', $this->generationObject(['status' => 'processing']), 'evt_processing_late');

        $this->assertSame(Generation::SUCCEEDED, $generation->refresh()->status);
        $this->assertSame(1, $user->ledgerEntries()->where('type', 'charge')->count());
    }

    public function test_a_failed_generation_is_free_and_returns_the_reservation(): void
    {
        $user = $this->userWithCredit('5.00');
        $generation = $this->submit($user);

        $this->deliver('generation.failed', $this->generationObject([
            'status' => 'failed',
            'error' => ['code' => 'generation_failed', 'message' => 'Could not draw that.'],
        ]));

        $generation->refresh();

        $this->assertSame(Generation::FAILED, $generation->status);
        $this->assertSame(0, $generation->charged_nano);
        $this->assertSame(Money::fromUsdString('5.00'), $user->fresh()->credit_balance_nano);
        $this->assertSame(0, $user->ledgerEntries()->where('type', 'charge')->count());
    }

    public function test_an_unsigned_webhook_is_rejected(): void
    {
        $this->postJson('/webhooks/pixelforge', ['id' => 'evt_unsigned', 'type' => 'generation.succeeded'])
            ->assertStatus(400);

        $this->assertSame(0, PixelforgeEvent::count());
    }

    public function test_generating_is_blocked_when_the_balance_cannot_cover_the_worst_case(): void
    {
        $user = $this->userWithCredit('0.01');

        $this->actingAs($user)
            ->post('/generations', ['prompt' => 'A lighthouse', 'size' => '1536x1024', 'quality' => 'high'])
            ->assertSessionHasErrors('prompt');

        $this->assertSame(0, Generation::count());
        $this->assertSame(Money::fromUsdString('0.01'), $user->fresh()->credit_balance_nano);
    }

    private function submit(User $user): Generation
    {
        $this->actingAs($user)
            ->post('/generations', ['prompt' => 'A lighthouse at dawn', 'size' => '1024x1024', 'quality' => 'low'])
            ->assertRedirect('/');

        return Generation::latest('id')->firstOrFail();
    }

    private function deliver(string $type, array $object, ?string $eventId = null): void
    {
        $eventId ??= 'evt_'.bin2hex(random_bytes(6));
        $payload = json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'created_at' => now()->toIso8601ZuluString(),
            'data' => ['object' => $object],
        ]);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, self::SECRET);

        $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'HTTP_Pixelforge-Signature' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertSuccessful();
    }

    private function userWithCredit(string $usd): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'credit_balance_nano' => Money::fromUsdString($usd),
        ]);
    }

    private function generationObject(array $overrides = []): array
    {
        return array_merge([
            'id' => 'gen_test_1',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A lighthouse at dawn',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => now()->toIso8601ZuluString(),
            'started_at' => null,
            'completed_at' => null,
        ], $overrides);
    }

    private function pricingDocument(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }
}
