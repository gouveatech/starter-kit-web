# GT-FRAMEWORK-100-STARTER-WEB-SAAS-P1.1

Segurança de contas no Starter Kit Web/SaaS. Agente: Claudinho. 28/12/2026.

> **Retomada:** P1.1 implementada, testada, publicada em `main` (privado) e com CI verde.
> Decisões fechadas: sessão parcial sem identidade; TOTP na aplicação; e-mail por fila cifrada; AES-256-GCM.
> Bloqueio: nenhum. Próximo passo: auditoria independente P2 por outro agente.

Este relatório é a entrega para a P2. **Não é uma homologação:** quem implementou não se autoaprova.

## Funcionalidades

- **2FA TOTP** (RFC 6238): QR Code local, ativação só após o primeiro código, desafio depois da senha sem
  identidade na sessão, limite por conta, cada código aceito uma vez, segredo cifrado com contexto por registro.
- **Códigos de recuperação:** dez de 80 bits, guardados como SHA-256, uso único atômico, regeneração invalida os
  anteriores, copiar e salvar no navegador.
- **Recuperação de senha:** token de 256 bits, uma hora, só o resumo no banco, uso único, resposta igual para
  conta inexistente, link a partir de `APP_URL`, sessões encerradas, 2FA preservada.
- **E-mail:** transportes `none`, `file` (só `local`) e `smtp` com TLS; fila cifrada e `scripts/send-mail.php`.
- **Sessões:** novo identificador a cada passo, encerramento das demais, reautenticação (senha e segundo fator)
  nas operações sensíveis.
- **Perfis:** `owner` sempre obrigado; outros por `AUTH_2FA_REQUIRED_ROLES`; aplicado no servidor.

## Arquivos e migrations

- Domínio: `app/Security/{Totp,SecretBox}.php`, `app/Auth/TwoFactor/`, `app/Auth/Recovery/`,
  `app/Auth/{LoginState,CapturingSession}.php`, `app/Mail/`.
- HTTP: `app/Http/Middleware/SecondFactorGate.php`, `app/Http/Protection.php`, `routes/web.php`, controllers
  `Login`, `SecondFactor`, `Security`, `Password`, `Account`; telas em `resources/views/pages/`.
- Migrations: `20261228000100_create_user_two_factor` (`user_two_factor`, `recovery_codes`) e
  `20261228000200_create_password_recovery` (`password_resets`, `mail_outbox`). Nenhuma migration antiga mudou.
- Operação: `scripts/{upgrade,send-mail,reset-two-factor}.php`, `tools/{web-smoke,apache-check,nginx-check}.sh`.
- Documentação: `docs/SECURITY-ACCOUNTS.md`, além de README, ameaças, arquitetura, testes e changelog.

## Dependências introduzidas

Do Packagist: `gouveatech/encryption`, `gouveatech/mailer` e `gouveatech/qrcode` (`^0.2.0`), mais `ext-openssl`.
As três bibliotecas são *source-available* (MIT com Commons Clause e adendo), não são de código aberto aprovado
pela OSI. Entra na análise de licenciamento (GT-LEGAL-003) antes de qualquer publicação do kit.

## Testes e resultados

| Verificação | Resultado |
|---|---|
| `composer check` (PHP 8.5.13, Windows) | 176 testes; PHPStan máximo sem erros; lint 130 arquivos; audit sem avisos |
| PHPUnit em 8.1.25, 8.3.30 e 8.4.20 (Windows) | 176 aprovados em cada |
| PHPUnit em 8.2.30 (Windows) | 172 aprovados e 4 falhas do teste de concorrência, corrigidas; só ele foi repetido |
| Instalação de produção (`tools/consumer-check.php`) | aprovada |
| Apache 2.4 do XAMPP, isolado, com mod_php 8.5 | 21 verificações aprovadas |
| Code Audit e `git-meta` | 0 achados |
| CI (commit `ae592ce`) | 15/15 aprovados: https://github.com/gouveatech/starter-kit-web/actions/runs/52286155396 |

A CI cobre PHP 8.1 a 8.5 em Ubuntu e Windows, MySQL 8.4, PostgreSQL 17, instalação de produção, Apache e
Nginx com PHP-FPM.

Regressões por comportamento: `TotpTest`, `AccountSecurityTest`, `TwoFactorTest`, `PasswordRecoveryTest`,
`ConcurrencyTest` (seis processos disputando código de recuperação, código TOTP, token e limite) e
`AccountScriptsTest`.

**Não testado:** envio por um servidor SMTP real; leitura do QR Code pelos aplicativos da Google e da Microsoft
em um aparelho (o TOTP é conferido com os vetores da RFC); acessibilidade com leitor de tela; HTTPS real atrás
de Apache ou Nginx (o cookie seguro é coberto por teste com `APP_ENV=production`).

## Defeitos encontrados e corrigidos

1. O script Composer `upgrade` era ignorado por colidir com um comando do Composer: virou `upgrade-app`.
2. O teste de concorrência falhava quando o PHP imprimia avisos de inicialização.
3. Ajustes dos testes da P1 ao 2FA obrigatório do `owner` e às novas migrations.

## Atualização de instalações existentes

`composer install` e `php scripts/upgrade.php`. **Mudança incompatível:** `APP_ENCRYPTION_KEY` passa a ser
obrigatória e os `owner` configuram o 2FA no próximo acesso.

## Riscos e limitações remanescentes

- A primeira ativação do 2FA é protegida só pela senha.
- TOTP pode ser retransmitido por uma página falsa; não há passkeys.
- Quem tem a senha pode esgotar as tentativas do segundo fator e travar a conta por uma janela.
- O log de acesso do servidor web registra o token no primeiro acesso ao link (uso único, uma hora).
- A requisição de recuperação tem pequena diferença de tempo entre conta existente e inexistente.
- Não há lista de sessões individuais, apenas encerramento de todas as outras.
- A entrega de e-mail depende de agendar `scripts/send-mail.php`.

## Evidências e pontos sugeridos para a P2

- Contornar o 2FA: `SecondFactorGate`, `LoginState`, `CapturingSession` e todas as rotas de `routes/web.php`.
- Atomicidade: `TwoFactor::verifyTotp`, `consumeRecoveryCode`, `DatabaseResetTokenStore::consume`,
  `DatabaseRateLimiter`, também em MySQL e PostgreSQL (o `ConcurrencyTest` roda nos três na CI).
- Criptografia e rotação de chave: `SecretBox`. TOTP: `Totp` contra a RFC 6238.
- Enumeração de contas e tempo de resposta em `/password/forgot`.

Commit funcional: `ae592ce`. O commit deste relatório só acrescenta o documento e usa `[skip ci]`.

Nada foi publicado: sem tag, Release, Packagist ou licença definitiva. Os arquivos novos pertencem à identidade
do processo (`LAB-ADAG\User`), sem anomalia de proprietário.
