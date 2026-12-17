<?php

namespace App\Exports\Admin\User;

use Maatwebsite\Excel\Concerns\{FromArray, ShouldAutoSize, WithHeadings, WithTitle};

/**
 * Planilha "Senhas geradas" (Administração → Usuários). Baixada na hora e apagada depois do envio: tem senha, por isso não
 * vai para o Controle Exportação nem fica guardada no servidor. Itens de AccessMessage::issued().
 */
class IssuedPasswordsExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /** @param list<array{name: string, email: string, company?: string, password: ?string}> $items */
    public function __construct(private readonly array $items, private readonly string $server)
    {
    }

    public function headings(): array
    {
        return ['Nome', 'E-mail', 'Empresa', 'Senha temporária', 'Servidor'];
    }

    public function array(): array
    {
        return array_map(fn (array $i) => [$i['name'], $i['email'], $i['company'] ?? '', $i['password'] ?? '', $this->server], $this->items);
    }

    public function title(): string
    {
        return 'Acessos';
    }
}
