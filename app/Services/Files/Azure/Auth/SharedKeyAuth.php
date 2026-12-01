<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use App\Services\Files\Azure\AzureSharedKey;
use InvalidArgumentException;
use SensitiveParameter;

/** Shared Key (chave da conta): compatibilidade e desenvolvimento local com o Azurite. */
final class SharedKeyAuth implements AzureBlobAuth
{
    private readonly string $binaryKey;

    public function __construct(private readonly string $account, #[SensitiveParameter] string $accountKey)
    {
        $key = base64_decode($accountKey, true);

        if ($key === false || $key === '') {
            throw new InvalidArgumentException('Azure: a chave da conta (AZURE_STORAGE_KEY) está ausente ou não é base64.');
        }
        $this->binaryKey = $key;
    }

    public function mode(): string
    {
        return self::SHARED_KEY;
    }

    public function authorize(string $method, string $url, array $headers, int $contentLength): array
    {
        return ['Authorization' => 'SharedKey ' . $this->account . ':' . AzureSharedKey::sign(
            AzureSharedKey::stringToSign($this->account, $method, $url, $headers, $contentLength),
            $this->binaryKey,
        )];
    }

    public function invalidate(): bool
    {
        return false;
    }

    /** Para a SAS de serviço (assinada com a chave da conta). */
    public function binaryKey(): string
    {
        return $this->binaryKey;
    }

    public function __debugInfo(): array
    {
        return ['mode' => self::SHARED_KEY, 'account' => $this->account];
    }
}
