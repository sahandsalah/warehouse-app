<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Tests\TestCase;

/** English and Kurdish (Sorani) with full right-to-left layout (spec section 9). */
class LanguageTest extends TestCase
{
    public function test_english_is_default_and_left_to_right(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Log in');
    }

    public function test_guest_can_switch_login_page_to_kurdish_rtl(): void
    {
        $this->from(route('login'))->post(route('locale.switch', 'ckb'))->assertRedirect(route('login'));

        $this->get(route('login'))->assertOk()
            ->assertSee('<html lang="ckb" dir="rtl">', false)
            ->assertSee('چوونەژوورەوە')
            ->assertSee('ناوی بەکارهێنەر');
    }

    public function test_logged_in_users_choice_is_saved_on_their_account(): void
    {
        $user = $this->controller();

        $this->actingAs($user)->from('/')->post(route('locale.switch', 'ckb'))->assertRedirect('/');
        $this->assertSame('ckb', $user->fresh()->language);

        // Remembered on the next visit (new session) because it is stored on the user.
        $this->flushSession();
        $this->actingAs($user->fresh())->get('/')->assertSee('dir="rtl"', false)->assertSee('سڵاو');
    }

    public function test_language_picked_on_login_page_is_saved_on_the_account(): void
    {
        $user = $this->controller(['username' => 'shwan', 'language' => 'en']);

        $this->post(route('locale.switch', 'ckb'));
        $this->post(route('login.store'), ['username' => 'shwan', 'password' => 'password']);

        $this->assertSame('ckb', $user->fresh()->language);
        $this->get('/')->assertSee('dir="rtl"', false);
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->post(route('locale.switch', 'fr'))->assertNotFound();
    }

    public function test_kurdish_pages_use_western_digits_and_keep_item_names_in_english(): void
    {
        $manager = $this->manager(['language' => 'ckb']);

        $html = $this->actingAs($manager)->get(route('settings.items.index'))->assertOk()
            ->assertSee('CT 200/5')            // item names stay English
            ->assertSee('کاڵاکان')             // page title in Kurdish
            ->getContent();

        // No Arabic-Indic (٠-٩) or Persian (۰-۹) digits anywhere in the page.
        $this->assertDoesNotMatchRegularExpression('/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u', $html);
    }

    public function test_validation_errors_are_translated_to_kurdish(): void
    {
        $manager = $this->manager(['language' => 'ckb']);

        $this->actingAs($manager)->from(route('settings.teams.create'))
            ->post(route('settings.teams.store'), ['name' => ''])
            ->assertSessionHasErrors(['name' => 'خانەی ناو پێویستە.']);
    }

    public function test_every_english_key_exists_in_kurdish(): void
    {
        foreach (glob(lang_path('en/*.php')) as $file) {
            $group = basename($file, '.php');
            if (in_array($group, ['validation', 'pagination_unused'], true)) {
                continue;   // Kurdish validation covers the rules this app uses; the rest falls back to English
            }
            $en = array_keys(Arr::dot(require $file));
            $ckbFile = lang_path("ckb/{$group}.php");
            $this->assertFileExists($ckbFile, "lang/ckb/{$group}.php is missing");
            $ckb = array_keys(Arr::dot(require $ckbFile));
            $this->assertSame([], array_values(array_diff($en, $ckb)), "Missing Kurdish keys in {$group}");
        }
    }
}
