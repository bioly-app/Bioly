<?php

declare(strict_types=1);

namespace Bioly\Support;

use RuntimeException;

/**
 * Secrets that must never live in the database: stored in data/config.php.
 * The same file can hold a few optional server settings the owner sets by hand
 * (see docs/09-sicherheit.md), because they belong to the host, not to the page.
 */
final class AppConfig
{
    /** @var array<mixed>|null contents of data/config.php */
    private ?array $values = null;

    public function __construct(private readonly string $file) {}

    public function exists(): bool
    {
        return is_file($this->file);
    }

    public function create(): void
    {
        if ($this->exists()) {
            return;
        }

        $values = ['key' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))];
        $php = "<?php\n\n// Bioly secrets. Never share or commit this file.\nreturn " . var_export($values, true) . ";\n";

        if (file_put_contents($this->file, $php, LOCK_EX) === false) {
            throw new RuntimeException('Could not write ' . $this->file);
        }

        @chmod($this->file, 0600);
        $this->values = $values;
    }

    /** Raw 32 byte key for encryption and HMAC. */
    public function key(): string
    {
        if (!$this->exists()) {
            throw new RuntimeException('data/config.php is missing. Run the installer.');
        }

        $key = $this->values()['key'] ?? null;

        return (is_string($key) ? base64_decode($key, true) : false) ?: throw new RuntimeException('Invalid key in data/config.php');
    }

    /** Optional on/off setting; false when it is missing or Bioly is not installed yet. */
    public function flag(string $name): bool
    {
        return ($this->values()[$name] ?? false) === true;
    }

    /** Optional text setting; empty when it is missing or Bioly is not installed yet. */
    public function text(string $name): string
    {
        $value = $this->values()[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /** @return array<mixed> */
    private function values(): array
    {
        if ($this->values === null) {
            $values = $this->exists() ? require $this->file : [];
            $this->values = is_array($values) ? $values : [];
        }

        return $this->values;
    }
}
