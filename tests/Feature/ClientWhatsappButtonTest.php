<?php

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ClientWhatsappButtonTest extends TestCase
{
    use RefreshDatabase;

    private const GTAG = "gtag('event', 'conversion', {'send_to': 'AW-10789904059/keTbCLPLxM0dELu9g5ko', 'value': 1.0, 'currency': 'MXN'});";

    public function test_button_code_includes_conversion_in_onclick(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();

        Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->call('editWhatsapp')
            ->set('whatsapp_number', '55 1234 5678')
            ->set('whatsapp_onclick', '<script>'.self::GTAG.'</script>')
            ->call('saveWhatsapp')
            ->assertHasNoErrors()
            ->assertSee(['Código para pegar en la web', 'Con conversión']);

        $client->refresh();
        $this->assertSame(self::GTAG, $client->whatsapp_onclick);
        $this->assertSame(
            "<a href=\"https://wa.me/525512345678\"\n   target=\"_blank\"\n   rel=\"noopener noreferrer\"\n   onclick=\"".self::GTAG."\">\n   Contactar por WhatsApp\n</a>",
            $client->whatsappButtonHtml(),
        );
    }

    public function test_message_label_and_quotes_are_escaped(): void
    {
        $client = Client::factory()->create([
            'whatsapp_number' => '+52 1 55 1234 5678',
            'whatsapp_label' => 'Escríbenos',
            'whatsapp_message' => 'Hola, quiero info',
            'whatsapp_onclick' => 'dataLayer.push({"event": "wa_click"});',
        ]);

        $html = $client->whatsappButtonHtml();
        $this->assertStringContainsString('href="https://wa.me/5215512345678?text=Hola%2C%20quiero%20info"', $html);
        $this->assertStringContainsString('onclick="dataLayer.push({&quot;event&quot;: &quot;wa_click&quot;});"', $html);
        $this->assertStringContainsString('Escríbenos', $html);
        $this->assertNull(Client::factory()->create()->whatsappButtonHtml());
    }

    public function test_onclick_attribute_wrapper_is_stripped_and_number_validated(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();

        Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->call('editWhatsapp')
            ->set('whatsapp_number', 'llámame')
            ->call('saveWhatsapp')
            ->assertHasErrors('whatsapp_number')
            ->set('whatsapp_number', '5512345678')
            ->set('whatsapp_onclick', 'onclick="'.self::GTAG.'"')
            ->call('saveWhatsapp')
            ->assertHasNoErrors();

        $this->assertSame(self::GTAG, $client->fresh()->whatsapp_onclick);
    }

    public function test_colaborador_cannot_edit(): void
    {
        Volt::actingAs($this->userWithRole('colaborador'))->test('clients.show', ['client' => Client::factory()->create()])
            ->assertDontSee('Configurar')
            ->call('editWhatsapp')
            ->assertForbidden();
    }
}
