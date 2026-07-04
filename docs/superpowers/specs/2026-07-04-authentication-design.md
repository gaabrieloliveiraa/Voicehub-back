# Authentication — Design

Data: 2026-07-04

## Contexto

O core do bounded context `SchedulingAndLessons` (Agendamentos + Alunos) já está implementado e testado, backend e frontend, mas sem nenhuma forma visual de autenticação — o único jeito de obter um token/sessão hoje é via `php artisan tinker` manual. Esta fatia entrega autenticação real de ponta a ponta: registro (com criação automática de tenant), login e logout, protegendo as telas já existentes.

Este documento cobre apenas Autenticação. As demais peças identificadas para "completar o sistema" (shell/navegação, gestão de alunos via UI, agenda de aulas, materiais de aula, billing) ficam para specs futuras, decompostas separadamente.

## Decisões

- **Modelo de registro:** auto-cadastro. Quem se registra vira automaticamente dono de um novo `Tenant` (mantém o modelo 1 usuário : 1 tenant já implementado em `SchedulingAndLessons`).
- **Estratégia de sessão:** Laravel Sanctum em modo SPA (cookie de sessão `httpOnly` + proteção CSRF), não Bearer token em localStorage. Reduz superfície de ataque contra roubo de token via XSS, já que o JavaScript do frontend nunca manipula o cookie de sessão diretamente.
- **Biblioteca de auth:** Laravel Fortify, em modo headless (sem views Blade). Fortify é mantido pela equipe do Laravel, já implementa corretamente rate limiting de login, regeneração de sessão (previne session fixation) e mensagens de erro genéricas — evitamos reimplementar essas garantias de segurança na mão.
- **Fora de escopo nesta fatia:** recuperação de senha, verificação de e-mail, autenticação de dois fatores, login social, "lembrar-me", telas de editar perfil/trocar senha. Todas exigiriam decisões adicionais (provedor de e-mail, UX de 2FA) que não bloqueiam o objetivo desta fatia (logar e navegar protegido).

## Backend (`voiceHUB-api`)

### Instalação e configuração

- `composer require laravel/fortify`, publicar config, registrar `FortifyServiceProvider` habilitando apenas `Features::registration()` (login/logout são sempre ativos no Fortify; registration é opt-in via feature flag).
- Sanctum já está instalado (Tasks 1/7 do core). Adicionar modo SPA stateful:
  - `SANCTUM_STATEFUL_DOMAINS` no `.env` incluindo o(s) domínio(s)/porta(s) do frontend (`localhost:5173`, `localhost:5174` em dev).
  - Middleware `EnsureFrontendRequestsAreStateful` adicionado ao grupo `api` em `bootstrap/app.php`.
  - `config/cors.php`: `supports_credentials => true`, `allowed_origins` com a(s) origem(ns) exata(s) do frontend — nunca `*` quando `supports_credentials` é `true` (isso é rejeitado pelos browsers e seria inseguro mesmo que não fosse).
- Rotas do Fortify (`/register`, `/login`, `/logout`) ficam fora do prefixo `/api` (padrão do Fortify), mas acessíveis pelo frontend graças ao domínio stateful configurado.
- As rotas já existentes em `routes/api.php` (`/api/appointments`, `/api/students/*`), todas atrás de `auth:sanctum`, passam a autenticar via cookie de sessão automaticamente — nenhuma mudança nelas é necessária.

### Criação de tenant no registro

- Ação customizada `App\Actions\Fortify\CreateNewUser` implementando `Laravel\Fortify\Contracts\CreatesNewUsers`:
  - Valida `name` (required|string|max:255), `email` (required|email|max:255|unique:users), `password` (required|confirmed, `Rules\Password::defaults()` — mínimo de complexidade padrão do Laravel).
  - Dentro de uma transação (via `TransactionManagerInterface` já existente do core, reaproveitado aqui): cria um `Tenant` e em seguida o `User` com o `tenant_id` do tenant recém-criado.
  - Registrada em `FortifyServiceProvider::boot()` via `Fortify::createUsersUsing(CreateNewUser::class)`.

### Segurança (mapeamento explícito para as regras do projeto)

- Hash de senha: `Hash::make` (bcrypt, padrão do Laravel) — dentro do conjunto permitido.
- Enumeração de usuário: mensagem genérica de "credenciais inválidas" no login, já padrão do Fortify — não expõe se o e-mail existe.
- Rate limiting: limiter `login` do Fortify (por e-mail+IP, já registrado por padrão) — não removê-lo.
- Fixação de sessão: Fortify regenera a sessão no login (padrão).
- CSRF: cookie `XSRF-TOKEN` do Sanctum, obtido via `GET /sanctum/csrf-cookie` antes de qualquer requisição de mutação (login/registro).
- CORS: restritivo por domínio exato, nunca wildcard com credenciais.

## Frontend (`voiceHUB-web`)

- Adicionar `react-router-dom` para múltiplas rotas (`/login`, `/register`, `/` protegida).
- `src/lib/apiClient.ts`: adicionar `withCredentials: true`.
- `src/lib/csrf.ts`: `ensureCsrfCookie()` — faz `GET` em `/sanctum/csrf-cookie` (fora do prefixo `/api`, direto na raiz do backend) antes de login/registro.
- `src/context/AuthContext.tsx` + hook `useAuth()`: estado `{ user, status: 'idle' | 'loading' | 'authenticated' | 'unauthenticated' }`, funções `login(email, password)`, `register(name, email, password, passwordConfirmation)`, `logout()`, e `checkSession()` chamado no boot da aplicação (via `GET /api/user`, rota já existente do scaffold) para saber se já existe uma sessão de cookie válida.
- `src/pages/LoginPage.tsx`, `src/pages/RegisterPage.tsx`: formulários com validação client-side "educada" (não substitui a do backend) e exibição de erros 422 por campo / mensagem genérica de credenciais inválidas.
- `src/components/ProtectedRoute.tsx`: redireciona para `/login` se `status !== 'authenticated'`; a página do formulário de agendamento (já existente) passa a ficar atrás dessa proteção.
- `App.tsx` reestruturado: `<BrowserRouter>` + `<AuthProvider>` envolvendo as rotas.

## Testes

Backend (PHPUnit, Feature):
- Registro cria `Tenant` + `User` vinculados corretamente; rejeita e-mail duplicado (422); rejeita senha fraca (422); rejeita confirmação de senha divergente (422); rejeita payloads com HTML/JS e SQLi clássico nos campos de texto.
- Login com credenciais válidas retorna sucesso e estabelece sessão (cookie); login com e-mail inexistente ou senha errada retorna a mesma mensagem genérica (protege contra enumeração); múltiplas tentativas falhas ativam o rate limiter do Fortify.
- Logout invalida a sessão (requisição autenticada subsequente retorna 401).
- Rota protegida existente (`/api/appointments`) aceita a sessão de cookie recém-criada sem nenhuma mudança de código nela.

Frontend: sem testes automatizados (mesmo padrão do core), verificado via `tsc --noEmit`, `npm run build`, e checagem real do fluxo completo com cookie-jar do `curl` (csrf-cookie → register → login → chamada autenticada → logout → chamada volta a dar 401), simulando exatamente o que o `AuthContext` fará.

## Fora de escopo nesta fatia

Recuperação de senha, verificação de e-mail, autenticação de dois fatores, login social, "lembrar-me", telas de editar perfil/trocar senha, shell de navegação com múltiplas seções (isso é uma fatia separada que consome esta).
