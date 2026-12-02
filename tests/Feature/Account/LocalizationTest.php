<?php

namespace Tests\Feature\Account;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    /** Every text passed to __() or trans_choice() in the app and its views. */
    private function textsInCode(): array
    {
        $texts = [];

        foreach ([app_path(), resource_path('views')] as $directory) {
            foreach (File::allFiles($directory) as $file) {
                preg_match_all("/(?:__|trans_choice)\('((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $matches);

                foreach ($matches[1] as $text) {
                    $texts[] = stripslashes($text);
                }
            }
        }

        return array_values(array_unique($texts));
    }

    /** A guard against adding a screen and forgetting its translation. */
    public function test_every_text_in_the_interface_has_a_translation_in_each_language(): void
    {
        $texts = $this->textsInCode();
        $this->assertNotEmpty($texts);

        foreach (array_keys(config('tracker.locales')) as $locale) {
            if ($locale === 'en') {
                continue;
            }

            $translations = json_decode(File::get(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

            // Each module's own file: lang/parts/{module}/{locale}.json.
            foreach (File::glob(lang_path("parts/*/{$locale}.json")) as $part) {
                $translations += json_decode(File::get($part), true, flags: JSON_THROW_ON_ERROR);
            }

            $this->assertSame([], array_values(array_diff($texts, array_keys($translations))), "Missing from lang/{$locale}.json");

            foreach ($translations as $text => $translation) {
                preg_match_all('/:[a-z]+/', $text, $expected);
                preg_match_all('/:[a-z]+/', $translation, $actual);
                sort($expected[0]);
                sort($actual[0]);

                $this->assertSame($expected[0], $actual[0], "Placeholders differ for \"{$text}\" in {$locale}");
            }
        }
    }

    public function test_a_visitor_can_switch_the_language_and_it_is_remembered(): void
    {
        $this->get('/login')->assertOk()->assertSee('Log in')->assertSee('lang="en"', false);

        $this->from('/login')->post('/locale', ['locale' => 'am'])->assertRedirect('/login');

        $this->get('/login')->assertOk()->assertSee('ግባ')->assertSee('lang="am"', false);
    }

    public function test_an_unsupported_language_is_rejected(): void
    {
        $this->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_pages_inside_an_organization_are_translated_too(): void
    {
        $admin = User::factory()->create();
        $organization = $this->organizationWith($admin);
        Project::factory()->for($organization)->create(['name' => 'Bole Office']);

        $this->actingAs($admin)->withSession(['locale' => 'am'])
            ->get("/orgs/{$organization->id}")
            ->assertOk()
            ->assertSee('ፕሮጀክቶች')
            ->assertSee('አባላት')
            ->assertSee('Bole Office')
            ->assertDontSee('Pending invitations');
    }
}
