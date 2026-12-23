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

## Envio e CI (vale para todo projeto da conta BrendonPietro)
Repositório privado gasta a cota mensal do GitHub Actions em cada job.
- Antes de enviar, rode neste computador a suíte em SQLite e em MySQL, Pint, build, testes no navegador e auditorias, e escreva o resultado no PR. MySQL só em banco descartável terminado em `_test`, nunca num banco local com dados reais.
- Commits locais à vontade, mas envie uma vez, com o trabalho pronto.
- Um PR por assunto grande, não um por ajuste. Atualização do pacote num app: uma por etapa, no fim.
- Repositório público não consome a cota: o que for genérico é testado aqui, no pacote.
- Com a cota esgotada, o merge pode ser feito com a suíte inteira verde no computador, registrada no PR.

Este repositório não tem suíte em MySQL nem testes no navegador: aqui, a suíte inteira é PHPUnit, Pint, `npm run test:js`, `npm run test:scss` e `composer audit`.
