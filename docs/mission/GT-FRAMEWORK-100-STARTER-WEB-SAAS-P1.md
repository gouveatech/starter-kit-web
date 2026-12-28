# GT-FRAMEWORK-100-STARTER-WEB-SAAS-P1

**Retomada:** P1 concluída e publicada no repositório privado; CI 13/13 em `f776465`.
Sem licença, tag, Release ou Packagist (aguarda GT-LEGAL-002). Próximo passo: auditoria independente P2.

Agente: Claudinho. Data: 27/12/2026.

**Veredito P1: candidato funcional pronto para auditoria independente P2.** P2, P3 e P4 não foram declaradas.

## Repositório

- `https://github.com/gouveatech/starter-kit-web` (**privado**, criado nesta missão pela sessão autenticada do
  proprietário; antes disso GitHub e Packagist respondiam 404 para o nome).
- Cópia local: `C:\xampp\htdocs\gouveatech-starter-kit-web`, ramo `main`.
- SHA funcional: `f776465` (o commit deste relatório só altera documentação).
- `composer.json` declara `"license": "proprietary"` como marcação de "sem licença concedida"; não há arquivo
  LICENSE. A licença do Skeleton (MIT) não foi reaproveitada. Packagist segue 404; não há tags.

## Arquitetura

Projeto criado a partir de `gouveatech/skeleton` 0.1.0 e composto por `FrameworkPreset`, com um container por
aplicação. Camadas: `app/` (contas, autenticação, painel, persistência, HTTP, console), `config/`,
`database/migrations/` (tenants, users, projects, auth_attempts), `resources/views/` (pt-BR), `routes/web.php`,
`scripts/` (create-env, migrate, create-user, seed-demo, lint). Detalhes em `docs/ARCHITECTURE.md`.

## Dependências públicas (Packagist, sem path nem VCS)

framework 0.1.0 (`213df5f`), admin 0.1.1 (`9b80a3b`), authentication 0.1.1, authorization 0.1.0, core 0.1.0,
dashboards 0.1.0, datagrid 0.1.1, datalayer 0.2.0, form-builder 0.1.1, http 0.1.0, logging 0.1.0,
multitenant 0.1.0, mvc 0.1.0, persistence 0.2.0, security 0.1.1, session 0.1.1, ui 0.1.1; nyholm/psr7 e as
interfaces PSR. `testing` 0.1.0, PHPStan e PHPUnit só em desenvolvimento. Produção: 28 pacotes. Todas as
dependências diretas são referenciadas pelo código.

## Funcionalidades

| Item | Entregue |
|---|---|
| A. Bootstrap e configuração | por ambiente; fora de `local` força debug desligado e cookie Secure |
| B. Página pública | `/`, `/health` |
| C. Login e logout | limite por conta e por endereço, sessão renovada |
| D. Rotas privadas | `authenticated()` |
| E. Autorização | contratos de `gouveatech/authorization`; papéis owner, editor, viewer |
| F. Painel | `gouveatech/admin` em `/admin`, recurso `projects`, `/reports` |
| G. Persistência | SQLite, MySQL, PostgreSQL; migrações com rollback; testes isolados |
| H. Multitenant | filtro por tenant em toda consulta e guarda por linha; testes de acesso cruzado |
| I. Erros | 403, 404, 422, 500 sem detalhes em produção |
| J. Observabilidade | uma linha de log por requisição, `X-Request-Id`, health |
| K. Configuração inicial | chave gerada localmente; senha nunca em argumento de linha de comando |
| L. Testes demonstrativos | `tests/` |

Fora do escopo, por decisão da missão: cobrança, assinaturas e pagamentos.

## Testes e resultados

- Local, PHP 8.5.13: `composer check` completo: validate --strict, lint (91 arquivos), 126 testes e 598
  asserções, PHPStan máximo sem erros, `composer audit` sem avisos.
- Local, PHP 8.1.25, 8.2, 8.3, 8.4 e 8.5: matriz PHPUnit (126 testes); a única falha foi o defeito 1 abaixo,
  corrigido e depois confirmado na CI em todas as versões.
- `tools/consumer-check.php`: `git archive`, instalação `--no-dev --classmap-authoritative`, setup e login HTTP real.
- CI [execução 52196972393](https://github.com/gouveatech/starter-kit-web/actions/runs/52196972393), 13/13:
  PHP 8.1–8.5 em Ubuntu e Windows, MySQL 8.4, PostgreSQL 17 e instalação de produção.
- GouveaTech Code Audit e `git-meta`: 0 achados.

## Defeitos encontrados e corrigidos

Durante a implementação: `SessionLoginRedirectResponder` sem o caminho de login; `LoggerInterface` registrado
duas vezes; testes herdados do Skeleton incompatíveis com banco obrigatório e textos em pt-BR.

Depois da implementação (os quatro eram dos testes, não do código da aplicação):

1. No Windows, o arquivo de log aberto impedia remover a pasta; `/health` seguia 200.
2. MySQL e PostgreSQL: a tabela renomeada `projects_gone` ficava no banco compartilhado e travava a limpeza.
3. Sessão ociosa de 2 s expirava na primeira requisição em runner lento (limite 6 s, pausa 8 s).
4. CI usava `actions/checkout@v4` (aviso de Node 20); atualizado para v5.

A linha `[gouveatech/logging] failure` na saída dos testes é esperada: vem do teste que remove a pasta de logs.

## Segurança

Controles e limites descritos em `docs/THREAT-MODEL.md` e `SECURITY.md`. Só dados sintéticos; nenhum sistema de
produção acessado; nenhum segredo no repositório.

## Limitações conhecidas

- Apache e Nginx não foram testados neste kit (testes HTTP usam o servidor embutido do PHP).
- Não há 2FA, recuperação de senha, tela de gestão de contas nem trilha de auditoria: não foram pedidos.
- Sessões em arquivo servem um único servidor. Atrás de proxy, o limite por endereço vê o IP do proxy.

## Bloqueios reais

Nenhum para a P2. Para publicação (P3/P4): a política de licenciamento (GT-LEGAL-002) não está concluída.

## Pendências para a P2

1. Auditoria independente de autenticação, autorização e isolamento entre tenants.
2. Homologação sob Apache e Nginx/PHP-FPM.
3. Conferir a documentação seguindo a instalação do zero.
4. Nota para a P3: o repositório privado consome minutos do GitHub Actions (Windows conta em dobro).

## Governança

Nenhum outro repositório foi alterado. Diretório modificado: somente `gouveatech-starter-kit-web` (dono NTFS
`LAB-ADAG\User`, igual à identidade do processo; sem anomalia). Commits somente com a identidade oficial.
