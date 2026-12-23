# Laravel Admin Panel (brendonpietro/laravel-admin-panel)

Painel administrativo reutilizável para apps Laravel 13, 100% próprio: design system em SCSS, componentes Blade/Livewire, auth, usuários/perfis/permissões (implementação própria), auditoria, configurações, importador/exportador e widgets de dashboard.

## Regras
- Genérico sempre: nenhum conceito de domínio dos apps que consomem o pacote (pedidos, estoque, receitas…) aqui.
- Sem dependências de UI de terceiros (Tailwind, Bootstrap, Filament, spatie/permission). Livewire e Alpine são permitidos.
- Tudo configurável pelo app que consome: config publicável, views publicáveis, tema (cores e logo) via tokens SCSS.
- Strings só via lang/ (pt_BR e en).
- Suporte a PHP 8.4 e 8.5. Testes com Orchestra Testbench, rodando na matriz do CI.
- Código, docs do README e commits em inglês (Conventional Commits).
- Pacote público: nunca versionar segredos, dados de clientes ou referências a apps ou projetos específicos que usam o pacote.

## Versões
- Quem usa o pacote fixa um commit ou uma versão: atualizar é um PR próprio no app, com a suíte inteira dele.
- Mudança que quebra quem usa o pacote só entra em versão maior (semver).
- Toda mudança entra no CHANGELOG.md, no mesmo PR.
