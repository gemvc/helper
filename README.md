# gemvc/helper

Helper utilities for the [GEMVC](https://gemvc.de) framework.

Composer package: `gemvc/helper`  
GitHub repo: [gemvc/helper](https://github.com/gemvc/helper)

> **WARNING**
>
> This is an **internal GEMVC ecosystem package**. It is designed to be installed **with** `gemvc/library`, not on its own.
>
> **Do not** run `composer require gemvc/helper` in a generic PHP project expecting a standalone utility library — several classes depend on `gemvc/library` (HTTP layer, system page paths, etc.) and **may not work** without the full framework in `vendor/`.
>
> Supported install path: `composer require gemvc/library` (which pulls in `gemvc/helper` automatically).

## Installation

Installed automatically with the framework:

```bash
composer require gemvc/library
```

`gemvc/library` requires `gemvc/helper` — you do not need a separate install in normal apps.

## Classes

| Class | Purpose |
|-------|---------|
| `ProjectHelper` | Project root, `.env`, URLs, library paths |
| `CryptHelper` | Password hashing (Argon2i) |
| `TypeChecker` | HTTP input validation — see [supported types](#version-110--schema-validation-types) below |
| `TypeHelper` | Type utilities (GUID, timestamps, reflection helpers) |
| `FileHelper` | AES-256-CBC file encryption |
| `ImageHelper` | WebP conversion |
| `JsonHelper`, `StringHelper`, `WebHelper` | General utilities |
| `ServerMonitorHelper`, `NetworkHelper` | Monitoring metrics |

Namespace: `Gemvc\Helper\` (unchanged from monorepo layout).

## Pairing with gemvc/library (no circular Composer dependency)

- **`gemvc/library` requires `gemvc/helper`** — normal app install path
- **`gemvc/helper` does NOT require `gemvc/library`** — avoids `library → helper → library` cycle

Some classes (`ChatGptClient`, legacy `TraceKitToolkit`) use `Gemvc\Http\*` from `gemvc/library` at **runtime** in real apps. When both packages are in `vendor/`, autoload resolves the real HTTP classes from the library.

This package ships **HTTP stubs** under `stubs/` for standalone PHPUnit/PHPStan only (`autoload-dev`). They are not used when the package is installed as a dependency of `gemvc/library`.

## Upgrading to 1.1.0

See [RELEASE_NOTES.md](RELEASE_NOTES.md#version-110--schema-validation-types).

**New `TypeChecker` types:** `decimal`, `decimal:P,S`, `hex`, `uuid`, `slug`, `positive_int`, `timestamp`, `jsonb` (alias of `json`).

```php
TypeChecker::check('decimal', '19.99');
TypeChecker::check('uuid', '550e8400-e29b-41d4-a716-446655440000');
TypeChecker::check('positive_int', '42', ['min' => 1, 'max' => 100]);
```

Requires `gemvc/library` **5.10.0+** for DB mapping and Request getters. Helper 1.1.0 adds validation only.

## Development

```bash
composer install
composer test
composer phpstan
```

Current release is **1.1.1**. See [RELEASE_NOTES.md](RELEASE_NOTES.md). Library **5.22.4** requires `gemvc/helper: ^1.1`.

## Authenticated encryption (development)

The new transport-independent `Gemvc\\Helper\\Crypto\\Aes256Gcm` and `EncryptedMessage` classes can be used without gemvc/library. They require ext-openssl with AES-256-GCM support. Other helper classes retain their existing installation requirements.

Use a 32-byte cryptographic key and nonempty canonical associated data. Ciphertext, 12-byte nonce and 16-byte tag remain separate raw binary strings. No HTTP framing or Base64 is imposed. The default payload limit is 1 MiB. The host must enforce nonce uniqueness through an appropriate per-key budget and rotation policy, authenticate peer context, and reject replays before side effects.

Legacy CryptHelper CBC methods retain their existing wire format for compatibility but are not suitable for new authenticated-message protocols: the legacy IV is not authenticated, and the legacy crypt method does not authenticate ciphertext. Do not silently migrate or fall back from AEAD to CBC. Existing encrypted data requires an explicit migration plan.

This additive API is under development; no release or production trust integration is implied.
