# Missão GT-FRAMEWORK-100-STARTER-WEB-SAAS-P2 — Auditoria Cruzada e Correções

- **Agente:** Maritaca (`maritaca`)
- **Repositório:** `https://github.com/gouveatech/starter-kit-web` (`C:\xampp\htdocs\gouveatech-starter-kit-web`)
- **Baseline auditado:** `da8be39` (documentação P1.1) / `ae592ce` (commit funcional P1.1)
- **Commit funcional entregue:** `2466d3b36701df3b9ee475ca37935906cb0b9d1a` (`fix(security): harden 2FA enrollment, password change, caching and upgrade`)
- **Escopo:** Auditoria independente e correção de defeitos comprovados nas entregas P1 e P1.1 do Starter Kit Web/SaaS, sem introdução de novas funcionalidades fora do escopo nem alterações em bibliotecas externas `gouveatech/*`.

> [!NOTE]
> Este relatório registra exclusivamente fatos, comportamentos e resultados de execução diretamente observados durante a auditoria. A verificação independente final destas correções cabe ao agente Claudinho, conforme a seção 16 da missão; não é declarada autoaprovação editorial/independente final.

---

## 1. Escopo efetivamente auditado

1. **Autenticação e sessão:** `routes/web.php`, `app/Http/Protection.php`, `app/Http/Middleware/SecondFactorGate.php`, `app/Auth/{LoginState,CapturingSession,AccessProvider,ApplicationContext,DatabaseRateLimiter,User,UserRepository}.php`, `app/Http/Controllers/{LoginController,LogoutController,AccountController,SecondFactorController,SecurityController,PasswordController}.php`, `app/Bootstrap/{FrontController,EnvironmentLoader,Settings,WebApplication}.php`.
2. **2FA (TOTP) e códigos de recuperação:** `app/Auth/TwoFactor/{TwoFactor,Reauthentication,RecoveryCodes,Policy,SecondFactorKind}.php`, `app/Security/{SecretBox,Totp}.php`, `resources/views/pages/{security,security-setup,second-factor,recovery-codes,account,login}.php`.
3. **Recuperação de senha e mensageria:** `app/Auth/Recovery/{DatabaseResetTokenStore,OutboxDelivery}.php`, `app/Mail/{MailSettings,Outbox,FileTransport}.php`.
4. **Isolamento multitenant e área administrativa:** `app/Admin/{AdminContextResolver,AdminFactory,ProjectDashboard,ProjectRepository,LoggedResourceRepository}.php`, `app/Http/Controllers/{AdminController,ReportsController}.php`.
5. **Banco de dados, migrations e CLI/upgrade:** `app/Database/{Database,DatabaseConfiguration}.php`, `app/Console/Project.php`, `database/migrations/20261227000100` a `20261228000200`, `scripts/{create-env,create-user,migrate,reset-two-factor,seed-demo,send-mail,upgrade,lint}.php`.
6. **Integrações `gouveatech/*` e smoke de produção:** `composer.json`, contratos em `vendor/gouveatech/{authentication,authorization,admin,security,session,persistence,qrcode,mailer}` (somente leitura), `tools/{consumer-check.php,web-smoke.sh,apache-check.sh,nginx-check.sh}` e `.github/workflows/ci.yml`.

---

## 2. Defeitos identificados, reprodução e correções

### Defeito 1 — **`CORRIGIDO`** Primeira ativação do 2FA protegida somente pela senha e configuração pendente sem vínculo de sessão

- **Comportamento incorreto e requisito violado:**
  - Conforme risco explicitado na seção 5 da missão e em `docs/THREAT-MODEL.md`, em contas cujo papel exige 2FA (`owner` ou `AUTH_2FA_REQUIRED_ROLES`) ou após remoção por `scripts/reset-two-factor.php`, `SecurityController::start()` delegava a `Reauthentication::check()`, que validava **apenas a senha** quando `TwoFactor::isEnabled($user->id)` era `false`. Qualquer terceiro que obtivesse a senha antes do proprietário podia acessar `/account/security/2fa/start` e `/account/security/2fa/confirm`, vincular o próprio autenticador, invalidar outras sessões em `renewSession()` e bloquear o dono legítimo.
  - Adicionalmente, `TwoFactor::begin()` gravava `pending_secret` em `user_two_factor` sem vincular a configuração pendente à sessão iniciadora, permitindo que outra sessão concorrente da mesma conta cancelasse, sobrescrevesse ou tentasse confirmar a ativação em curso.
- **Reprodução:** Em `/account/security`, autenticar como `owner` sem 2FA (`DELETE FROM user_two_factor`) e enviar `POST /account/security/2fa/start` apenas com `password` retornava HTTP `200` com o QR Code e o segredo Base32, permitindo concluir `POST /account/security/2fa/confirm` sem qualquer prova fora da banda. Em sessões paralelas de `editor`, uma segunda sessão conseguia acionar `/account/security/2fa/cancel` ou `/2fa/confirm` sobre a etapa iniciada pela primeira.
- **Causa raiz:** Ausência de código de ativação inicial (`enrollment_code_hash`) no provisionamento/reset de contas obrigatórias e ausência de identificador de sessão pendente (`pending_session_hash`) na tabela `user_two_factor`.
- **Correção implementada:**
  - Criada a migration portável `database/migrations/20261228000300_add_two_factor_enrollment_protection.php`, adicionando `enrollment_code_hash` (`VARCHAR(64) NULL`) e `pending_session_hash` (`VARCHAR(64) NULL`) em `user_two_factor` (com `dropColumn` em `down()`).
  - Em `App\Auth\TwoFactor\TwoFactor`: adicionados `issueEnrollmentCode()` (80 bits no formato `XXXX-XXXX-XXXX-XXXX` ou código explícito com mínimo de 12 caracteres, armazenado exclusivamente em digest SHA-256), `hasEnrollmentCode()` e `verifyEnrollmentCode()` (`hash_equals`); vinculação de `pending_secret`, `pendingSecret()`, `cancel()` e `confirm()` a `pending_session_hash`; consumo atômico de `enrollment_code_hash` e limpeza de `pending_session_hash` dentro da transação de `confirm()`; preservação de `enrollment_code_hash` quando o usuário aciona `cancel()`; normalização de espaços no código em `confirm()` alinhada a `verifyTotp()`.
  - Em `App\Auth\TwoFactor\Reauthentication::check()`: exigência de `enrollment_code` quando `$requireEnrollmentCode === true`, validada **depois** da senha e sob o mesmo balde de limite de tentativas (`reauthentication|{user_id}`), sem reiniciar o contador em falha.
  - Em `App\Http\Controllers\SecurityController` e `resources/views/pages/security.php`: exigência do campo `setup_code` quando o papel requer 2FA ou quando existe `enrollment_code_hash` (incluindo pós-reset), geração de token de sessão `app.two_factor.setup_session` por tentativa de ativação e recusa clara quando uma conta obrigatória não possui código inicial emitido.
  - Em `App\Accounts\Accounts::createUser()`, `App\Console\Project`, `scripts/create-user.php`, `scripts/reset-two-factor.php`, `scripts/seed-demo.php` e `scripts/upgrade.php`: emissão automática de código de ativação único exibido apenas na criação (`owner`/papéis obrigatórios; aceita `APP_2FA_SETUP_CODE`), no reset por operador e no upgrade de contas obrigatórias ativas existentes sem 2FA.
  - Atualizados `tools/consumer-check.php`, `tools/web-smoke.sh`, `tools/apache-check.sh`, `tools/nginx-check.sh`, `docs/SECURITY-ACCOUNTS.md` e `docs/THREAT-MODEL.md`.
- **Regressões adicionadas:** `TwoFactorTest::testAnOwnerWithoutASecondFactorReachesOnlyItsConfiguration`, `TwoFactorTest::testFirstOwnerEnrollmentRejectsPasswordAloneAndLimitsSetupCodeAttempts`, `TwoFactorTest::testAnotherSessionCannotConfirmOrCancelPendingEnrollment`, `AccountSecurityTest::testEnrollmentCodeHashesAreVerifiedSafely`, `AccountScriptsTest::testAnOperatorCanRemoveALostSecondFactor`, `AccountScriptsTest::testCreateUserForRequiredRoleIssuesASetupCode` e `AccountsTest::testMigrationsCanBeUndoneAndAppliedAgain` (`7` migrations).

### Defeito 2 — **`CORRIGIDO`** Troca de senha em `/account/password` consumia código 2FA/recuperação antes de validar senha atual e política da nova senha

- **Comportamento incorreto e requisito violado:** Em `App\Http\Controllers\AccountController::updatePassword()`, `$this->twoFactor->verify($user->id, $code)` era chamado **antes** de `$this->accounts->changePassword($user, $current, $new)`. Caso o usuário digitasse a `current_password` errada ou uma `new_password` fora da política (por exemplo, menor que o mínimo de 12 caracteres ou acima de 72 bytes), um código de recuperação de uso único era permanentemente marcado como utilizado (ou o passo TOTP corrente era consumido). Viola os requisitos de integridade e consumo único dos códigos de recuperação e da reautenticação (seções 5 e 6).
- **Reprodução:** Submeter `POST /account/password` autenticado com 2FA ativo, informando `current_password` inválida ou `new_password` curta junto de um código de recuperação válido: a resposta era HTTP `422`, porém `recovery_codes.used_at` passava a ser preenchido no banco, inutilizando aquele código para uma tentativa válida em seguida.
- **Causa raiz:** Ordem inversa de validação em `AccountController::updatePassword()` e uso de `Accounts::changePassword()` após a verificação do 2FA.
- **Correção implementada:** Adicionados `validateNewPassword()`, `verifyCurrentPassword()` e `replaceValidatedPassword()` em `App\Accounts\Accounts` (preservando `changePassword()`), e reordenado `AccountController::updatePassword()` para: (1) validar tipo/confirmação/tamanho e política da nova senha antes de consumir tentativas; (2) adquirir o balde `password|{user_id}`; (3) verificar `current_password`; (4) só então verificar/consumir TOTP ou código de recuperação; (5) persistir a nova senha com compare-and-swap de versão, encerrar sessão e redirecionar para `/login`.
- **Regressão adicionada:** `TwoFactorTest::testFailedPasswordChangeDoesNotConsumeARecoveryCode`.

### Defeito 3 — **`CORRIGIDO`** `scripts/upgrade.php` falhava quando `.env` continha `APP_ENCRYPTION_KEY=""` (vazia com aspas ou espaços) e não provisionava ativação 2FA de `owner` legado

- **Comportamento incorreto e requisito violado:** A expressão `/^APP_ENCRYPTION_KEY=[^\r\n]+/m` em `scripts/upgrade.php` considerava `APP_ENCRYPTION_KEY=""`, `APP_ENCRYPTION_KEY=''` ou espaços em branco como valor já preenchido, deixando o `.env` inválido e quebrando a etapa seguinte (`Project::open($root)->migrate()`) com `BootstrapException`. Além disso, em bancos atualizados com contas `owner` ativas preexistentes sem 2FA, não havia emissão de código inicial de ativação. Viola a seção 9 (atualização de instalação existente e tratamento da chave obrigatória).
- **Reprodução:** Criar `.env` com `APP_ENCRYPTION_KEY=""` e executar `php scripts/upgrade.php`: o script não preenchia a chave e falhava com `BootstrapException` ao abrir o projeto.
- **Causa raiz:** Regex permissiva em `scripts/upgrade.php` e ausência de emissão única de códigos de ativação para contas obrigatórias legadas sem 2FA.
- **Correção implementada:** Ajustado `scripts/upgrade.php` para reconhecer linhas vazias (`APP_ENCRYPTION_KEY=`, `""`, `''` ou espaços) e gerar a chave AES-256-GCM sem sobrescrever chaves reais nem duplicar em reexecuções; incluída chamada idempotente a `$project->issueMissingRequiredEnrollmentCodes()` após `migrate()`.
- **Regressão adicionada:** `AccountScriptsTest::testUpgradingFillsQuotedEmptyKeyAndIssuesSetupCodesForOwners`.

### Defeito 4 — **`CORRIGIDO`** Respostas de formulários sensíveis sem `Cache-Control: no-store` (`/login`, `/login/verify`, `/account`) e hardening em reset de senha

- **Comportamento incorreto:** `LoginController::form()`, `SecondFactorController::form()` e `AccountController::page()` não enviavam `Cache-Control: no-store` (diferentemente de `SecurityController`, `PasswordController` e `Admin`), permitindo retenção em cache local/intermediário de tokens CSRF e, em `/account`, de dados da conta (`nome`, `e-mail`, `organização`, `papel`). Adicionalmente, `PasswordController::update()` não filtrava byte `NUL` (`\0`) antes de enviar à camada `PasswordRecoveryManager::complete()`, e `DatabaseResetTokenStore::consume()` omitia `context = ?` no `DELETE` final (já filtrado no `SELECT`).
- **Correção implementada:** Adicionado `->withHeader('Cache-Control', 'no-store')` em `LoginController::form()`, `SecondFactorController::form()` e `AccountController::page()`; adicionado `!str_contains($new, "\0")` na validação prévia de `PasswordController::update()`; incluído `AND context = ?` no `DELETE` de `DatabaseResetTokenStore::consume()`.
- **Regressão adicionada:** `TwoFactorTest::testAuthenticationAndAccountFormsSendNoStore`.

---

## 3. Pontos auditados sem defeito comprovado (mantidos intactos)

- **`VERIFICADO` Fluxo geral de autenticação, CSRF e sessão (`AuthenticationTest`, `ProductionTest`, `SessionExpiryTest`, `RoutesTest`):** `CapturingSession` impede gravação de identidade antes do 2FA; `LoginState::secondFactorGiven()` vincula a marca ao `version` da conta; `SecondFactorGate` unifica autenticação + 2FA em toda rota protegida (`routes/web.php`); cookies `__Host-gtsession` com `Secure`, `HttpOnly`, `SameSite=Lax` fora de `local`; regeneração de ID e invalidação de tokens CSRF no login, na 2FA e no logout.
- **`VERIFICADO` Atomicidade e limites sob concorrência (`ConcurrencyTest`):** Código TOTP (`last_step < ?`), código de recuperação (`used_at IS NULL`), token de recuperação (`DELETE ... WHERE token_digest = ?`) e `DatabaseRateLimiter` passam integralmente com 6 processos concorrentes em PHP 8.5.13 e PHP 8.2.30.
- **`VERIFICADO` Isolamento multitenant e autorizações (`TenantIsolationTest`, `AuthorizationTest`):** `AccessProvider`, `AdminContextResolver`, `AdminFactory` e `ProjectRepository` obtêm o tenant exclusivamente da conta autenticada no banco e filtram todas as consultas e gravações pelo `tenant_id` da sessão, devolvendo `404` para IDs de outro tenant e `403` para permissões não declaradas.
- **`VERIFICADO` Recuperação de senha sem bypass de 2FA (`PasswordRecoveryTest`):** Troca de senha por link não altera nem desabilita `user_two_factor`, invalida sessões anteriores (`version` + `session->invalidate()`) e protege o link em sessão após redirecionamento `303`.
- **`VERIFICADO` Pendência anterior do PHP 8.2 (seção 11.C):** Executada a suíte completa de testes no PHP `8.2.30` local (`C:\xampp\php82\php.exe vendor/bin/phpunit`), mesmo na presença do aviso de inicialização do Xdebug ausente no `php.ini` local: **183/183 testes aprovados (1047 asserções)** após a correção P1.1 `ae592ce` e após todas as correções desta P2.

---

## 4. Resultados das verificações

| Verificação | Estado | Resultado observado após a edição final |
|---|---|---|
| `composer validate` (via `composer check`, PHP 8.5.13) | **`VERIFICADO`** | `./composer.json is valid` |
| Lint PHP (`php scripts/lint.php`, PHP 8.5.13) | **`VERIFICADO`** | `PHP lint passed for 131 files.` |
| PHPUnit suíte completa no PHP 8.5.13 (`composer check`) | **`VERIFICADO`** | `OK (183 tests, 1047 assertions)` em `07:22.998` |
| PHPUnit suíte completa no PHP 8.2.30 | **`VERIFICADO`** | `OK (183 tests, 1047 assertions)` em `03:51.522` |
| PHPStan nível `max` (`phpstan.neon.dist`) | **`VERIFICADO`** | `[OK] No errors` |
| `composer audit` | **`VERIFICADO`** | `No security vulnerability advisories found.` |
| Instalação de produção (`php tools/consumer-check.php` sobre `HEAD` `2466d3b`) | **`VERIFICADO`** | `Consumer check passed.` (`git archive` sem dev deps, setup code obrigatório testado ponta a ponta em HTTP real) |
| GouveaTech Code Audit (`gtaudit.py scan --changed` e `git-meta`) | **`VERIFICADO`** | `0` achados de conteúdo (`26` arquivos) e `0` achados de autoria em `2466d3b` (`git-guard` ativo e aprovado) |
| Push e SHA remoto (`git push origin main` + `git ls-remote`) | **`VERIFICADO`** | `refs/heads/main` em `2466d3b36701df3b9ee475ca37935906cb0b9d1a` |
| GitHub Actions CI (`ci.yml`: matrix Ubuntu/Windows PHP 8.1–8.5, MySQL 8.4, PostgreSQL 17, Apache, Nginx+FPM) | **`NÃO VERIFICADO`** | Sem `gh` CLI ou `GH_TOKEN`/`GITHUB_TOKEN` autenticado no ambiente local para consultar o status da execução privada no GitHub (`API REST` retornou `404` sem autenticação) |
| Envio SMTP real (seção 11.A) | **`NÃO VERIFICADO`** | Sem servidor SMTP autorizado/configurado nesta missão; apenas `FileTransport` e `InMemoryTransport`/falha simulada testados |
| Leitura física de QR Code em celular (seção 11.B) | **`NÃO VERIFICADO`** | Sem teste físico em aparelho; validado o SVG gerado por `gouveatech/qrcode` com URI `otpauth://totp/...` e códigos TOTP conforme vetores RFC 6238 |
| Execução local com MySQL 8.4, PostgreSQL 17, Apache e Nginx/FPM | **`NÃO VERIFICADO`** | Sem banco de teste isolado autorizado localmente nem PostgreSQL/Docker/Nginx configurados localmente (coberto pela matriz da CI) |
| PHP 8.1 e 8.3 locais | **`BLOQUEADO`** | Instalações locais `C:\xampp\php-8.1.25` e `C:\xampp\php83` sem extensões carregáveis (`extension_dir` apontando para `C:\xampp\php\ext`) |

---

## 5. Arquivos modificados e adicionados no commit funcional (`2466d3b`)

- **Migration nova:** `database/migrations/20261228000300_add_two_factor_enrollment_protection.php`
- **Domínio / Segurança / HTTP:**
  - `app/Auth/TwoFactor/TwoFactor.php`
  - `app/Auth/TwoFactor/Reauthentication.php`
  - `app/Auth/Recovery/DatabaseResetTokenStore.php`
  - `app/Accounts/Accounts.php`
  - `app/Console/Project.php`
  - `app/Http/Controllers/SecurityController.php`
  - `app/Http/Controllers/AccountController.php`
  - `app/Http/Controllers/LoginController.php`
  - `app/Http/Controllers/SecondFactorController.php`
  - `app/Http/Controllers/PasswordController.php`
  - `resources/views/pages/security.php`
- **Scripts operacionais:** `scripts/create-user.php`, `scripts/reset-two-factor.php`, `scripts/seed-demo.php`, `scripts/upgrade.php`
- **Testes, ferramentas de CI e documentação:**
  - `tests/Unit/AccountsTest.php`, `tests/Unit/AccountSecurityTest.php`
  - `tests/Feature/TwoFactorTest.php`, `tests/Feature/AccountScriptsTest.php`
  - `tools/consumer-check.php`, `tools/web-smoke.sh`, `tools/apache-check.sh`, `tools/nginx-check.sh`
  - `docs/SECURITY-ACCOUNTS.md`, `docs/THREAT-MODEL.md`

---

## 6. Pendências externas, riscos remanescentes e melhorias opcionais (não implementadas)

### Pendências externas para fechamento operacional
1. Acompanhar e confirmar a conclusão `15/15` da execução da GitHub Actions CI para o commit `2466d3b` (cobrindo PHP 8.1–8.5 em Ubuntu/Windows, MySQL 8.4, PostgreSQL 17, Apache e Nginx+PHP-FPM).
2. Quando autorizado, validar envio com servidor SMTP real e leitura física do QR Code em aplicativo autenticador de aparelho móvel.
3. Execução da verificação independente final pelo Claudinho.

### Riscos remanescentes documentados
- Papéis em que a 2FA é opcional (`editor`, `viewer`) e que não receberam código de ativação por CLI continuam podendo ativar o primeiro 2FA apenas com a senha (protegidos por vínculo à sessão durante a configuração).
- O balde de limite por endereço IP usa `REMOTE_ADDR`; atrás de proxy reverso sem repasse confiável do IP real, todos os visitantes compartilham o mesmo limite.
- TOTP continua sujeito a phishing em tempo real por página falsa (sem passkeys/WebAuthn); não há verificação contra senhas vazadas.
- O log de acesso do servidor web registra o token do link de recuperação na primeira requisição `GET /password/reset?token=...` (token de uso único com validade de 1 hora).

### Melhorias opcionais identificadas (não implementadas por estarem fora do escopo de defeitos)
- Envio automático por e-mail de código de confirmação no primeiro vínculo opcional (`editor`/`viewer`) quando `MAIL_TRANSPORT` estiver habilitado.
- Comando CLI dedicado para consultar/gerenciar trilha de auditoria administrativa persistida em banco (atualmente ações do Admin vão para o log estruturado via `LoggedResourceRepository`).
- Listagem e revogação individual de sessões ativas em `/account/security` (requer armazenamento centralizado de índice de sessões por usuário).

---

## 7. Fechamento P2 (`GT-FRAMEWORK-100-P2-FECHAMENTO` — sobre a run `52320489463`)

- **Run analisada:** Workflow run `52320489463` (`11/15` aprovados no commit `2466d3b`).
- **Causa identificada e corrigida (MySQL e PostgreSQL — `AccountScriptsTest`):**
  - Em `tests/Feature/AccountScriptsTest.php::testUpgradingFillsQuotedEmptyKeyAndIssuesSetupCodesForOwners()`, o teste criou os usuários no banco configurado por `$project->environment()` (`STARTER_TEST_DB_DRIVER` = `mysql` ou `pgsql`), mas executou `$this->script($project, 'upgrade.php', [], false)` removendo as variáveis `DB_*` do processo sem incluí-las no `.env` temporário. Assim, `upgrade.php` abriu um arquivo SQLite vazio e não encontrou `legacy@example.test`. Além disso, `$opened->migrate()` não reiniciava as tabelas de servidor antes do teste.
  - **Correção (`fb5b2f1`):** Propagadas as chaves `DB_*` de `$project->environment()` para o `.env` temporário e chamado `$project->migrate()` antes do provisionamento de `legacy@example.test` e `editor@example.test`.
- **Investigação de PHP 8.3 Ubuntu e PHP 8.1 Windows (`/login/verify` retornando HTTP 500):**
  - Não reproduzida localmente após execuções completas em todas as versões locais disponíveis: PHP `8.1.25` (`183/183`, `1047` asserções + `AccountScriptsTest` `4/4` pós-correção), PHP `8.3.30` (`183/183` + 5 execuções seguidas de `/login/verify` em `TwoFactorTest` `25/25` + `AccountScriptsTest` `4/4` pós-correção) e PHP `8.5.13` (`AccountScriptsTest` + `TwoFactorTest` `25/25`, PHPStan `max` sem erros e `composer lint` limpo). Também validado o teste de GC forçado de sessão (`session.gc_divisor = 1`) em 20 ciclos sem HTTP 500.
  - Sem acesso ao log remoto dos jobs da run `52320489463` neste ambiente (`gh` ausente, API REST do repositório privado retorna `404` sem token), a causa da falha intermitente em `/login/verify` nos dois jobs permanece **não reproduzida / `NÃO VERIFICADA`** localmente.
- **Commit funcional entregue:** `fb5b2f1db56aaad930c9058937d1d4f35e7417b0` (`test(scripts): preserve database settings in upgrade test env`).
- **Estado da CI para `fb5b2f1`:** **`BLOQUEADO`** para consulta automática neste ambiente (`gh=False`, repositório privado sem token autenticado); pendente de confirmação externa na UI/CLI autenticada do GitHub Actions antes da verificação cruzada final pelo Claudinho.
