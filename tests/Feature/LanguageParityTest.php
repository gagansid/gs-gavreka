<?php

namespace Tests\Feature;

use Tests\TestCase;

class LanguageParityTest extends TestCase
{
    /** @return array<int, string> */
    private static function flatten(array $lines, string $prefix = ''): array
    {
        $keys = [];
        foreach ($lines as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            $keys = is_array($value) && $value !== [] ? array_merge($keys, self::flatten($value, $path)) : array_merge($keys, [$path]);
        }

        return $keys;
    }

    public function test_indonesian_and_english_language_files_have_identical_keys(): void
    {
        $files = collect(glob(lang_path('en/*.php')))->merge(glob(lang_path('id/*.php')))->map(fn ($path) => basename($path))->unique()->sort()->values();
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertFileExists(lang_path('id/'.$file), "lang/id/$file is missing");
            $this->assertFileExists(lang_path('en/'.$file), "lang/en/$file is missing");
            $en = self::flatten(require lang_path('en/'.$file));
            $id = self::flatten(require lang_path('id/'.$file));
            $this->assertSame([], array_values(array_diff($en, $id)), "Keys missing from lang/id/$file");
            $this->assertSame([], array_values(array_diff($id, $en)), "Keys missing from lang/en/$file");
        }
    }

    public function test_indonesian_validation_messages_are_used_for_nested_rules(): void
    {
        app()->setLocale('id');
        $this->assertSame('Nama harus terdiri dari 2 sampai 5 karakter.', validator(['nama' => 'a'], ['nama' => 'between:2,5'], [], ['nama' => 'Nama'])->errors()->first('nama'));
        $this->assertStringContainsString('huruf kecil', validator(['x' => 'ABC'], ['x' => 'lowercase'])->errors()->first('x'));
    }
}
