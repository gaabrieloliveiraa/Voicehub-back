# SchedulingAndLessons — Core Design

Data: 2026-07-03

## Contexto

voiceHUB é um SaaS multi-tenant para profissionais da voz (professores de canto e
fonoaudiólogos). Este documento especifica a primeira fatia vertical do sistema: o
bounded context `SchedulingAndLessons`, cobrindo Agendamentos (Appointments) e Alunos
(Students), do domínio até o formulário React que os cria.

## Repositórios

Dois repositórios git separados e independentes, irmãos dentro de
`d:/Empresa - Revenode/`:

- `voiceHUB-api/` — Laravel 11 atuando puramente como API REST (Sanctum, JSON).
- `voiceHUB-web/` — React 19 + TypeScript + Tailwind CSS (Vite), consumindo a API via
  Axios.

A pasta `voiceHUB/` original fica sem uso.

## Multi-tenancy

- Estratégia: single database, discriminação por coluna `tenant_id`.
- Modelo 1:1 usuário-tenant: cada usuário autenticado pertence a exatamente um
  `tenant_id` (coluna em `users`). Não há troca de tenant ativo nesta entrega.
- Isolamento garantido por um Eloquent Global Scope (`TenantScope`) aplicado a todo
  model tenant-aware, que:
  - Filtra automaticamente toda query por `tenant_id = auth()->user()->tenant_id`.
  - Preenche `tenant_id` automaticamente na criação (`creating` event), nunca aceito
    do client.
- `tenant_id` nunca é lido de input do request — sempre do usuário autenticado.

## Autenticação

Laravel Sanctum (token/SPA auth). Todas as rotas de negócio ficam atrás do middleware
`auth:sanctum` + rate limiting (`throttle`).

## Banco de dados

MySQL. Constraints de defesa em profundidade a nível de banco (FK, `NOT NULL`, checagem
`end_time > start_time` onde o MySQL suportar via `CHECK`), mesmo que a validação
principal viva no domínio.

## Arquitetura (Hexagonal + DDD)

```
app/
├── Domain/SchedulingAndLessons/
│   ├── Entities/            (Appointment, Student — PHP puro)
│   ├── ValueObjects/        (AppointmentPeriod)
│   ├── Enums/                (AppointmentType, AppointmentStatus)
│   ├── Exceptions/           (AppointmentConflictException, ...)
│   └── Ports/                (AppointmentRepositoryInterface,
│                               StudentRepositoryInterface,
│                               TransactionManagerInterface)
├── Application/SchedulingAndLessons/
│   ├── DTOs/                 (CreateAppointmentDTO, CreateStudentDTO, ...)
│   └── UseCases/
│       ├── CreateAppointmentUseCase
│       ├── CreateStudentUseCase
│       ├── UpdateStudentUseCase
│       ├── ListStudentsUseCase
│       ├── GetStudentUseCase
│       └── DeleteStudentUseCase
└── Infrastructure/SchedulingAndLessons/
    ├── Persistence/Eloquent/
    │   ├── Models/           (AppointmentModel, StudentModel)
    │   ├── Scopes/            (TenantScope)
    │   └── Repositories/      (EloquentAppointmentRepository,
    │                            EloquentStudentRepository)
    ├── Transaction/           (LaravelTransactionManager)
    └── Http/
        ├── Controllers/       (AppointmentController, StudentController)
        └── Requests/          (StoreAppointmentRequest, StoreStudentRequest,
                                  UpdateStudentRequest)
```

O Domain não depende de nada do Laravel. A Application depende apenas de Ports
(interfaces) do Domain — nunca de implementações concretas (DIP). A Infrastructure é
onde tudo é ligado: Providers fazem o bind das interfaces às implementações Eloquent.

## Domínio

### `AppointmentType` (enum)
`CANTO` | `FONO`. Rejeita qualquer outro valor.

### `AppointmentStatus` (enum)
`SCHEDULED` (padrão ao criar) | `COMPLETED` | `CANCELED`. As transições
(completar/cancelar) não são implementadas nesta entrega — o enum existe para não
travar o próximo passo (materiais de aula só podem ser anexados a agendamentos
`COMPLETED`).

### `AppointmentPeriod` (Value Object, imutável)
Campos: `date`, `startTime`, `endTime`. Invariante no construtor: `endTime > startTime`,
senão lança `InvalidPeriodException`. Método `overlaps(AppointmentPeriod $other): bool`
— regra pura de conflito de horário (mesma data, intervalos se cruzam), testável sem
banco.

### `Appointment` (Entity)
`id`, `tenantId`, `studentId`, `type` (`AppointmentType`), `period`
(`AppointmentPeriod`), `status` (`AppointmentStatus`). Construído sempre com status
`SCHEDULED`. Não conhece Eloquent, não conhece HTTP.

### `Student` (Entity)
`id`, `tenantId`, `name`, `email`, `phone` (opcional). Invariante: `name` e `email`
obrigatórios e não vazios (validação de formato fica na camada HTTP/FormRequest; a
entidade garante apenas que não chega vazio ao domínio).

### Ports
- `AppointmentRepositoryInterface`: `save(Appointment): Appointment`,
  `findConflicting(tenantId, date, AppointmentPeriod, excludeId = null): Appointment[]`,
  `findById(tenantId, id): ?Appointment`.
- `StudentRepositoryInterface`: `save`, `findById`, `findAll(tenantId)`, `update`,
  `delete`.
- `TransactionManagerInterface`: `run(callable $work): mixed` — permite à Application
  orquestrar uma transação atômica sem conhecer `DB::transaction()`.

## Regra de conflito de horário (race condition)

Requisito de segurança: duas requisições simultâneas de criação de agendamento para o
mesmo tenant/horário não podem ambas ter sucesso.

Implementação: `CreateAppointmentUseCase` executa tudo dentro de
`TransactionManager->run()`. Dentro da transação, `EloquentAppointmentRepository::
findConflicting()` usa `lockForUpdate()` nas linhas de `appointments` daquele
`tenant_id` + `date`, forçando serialização entre requisições concorrentes que tentem
agendar no mesmo tenant/dia. A checagem de sobreposição em si usa
`AppointmentPeriod::overlaps()` (lógica pura de domínio) sobre os agendamentos travados.
Se houver conflito, lança `AppointmentConflictException` → controller mapeia para HTTP
409. Fail closed: qualquer exceção não tratada aborta a transação (rollback), nada é
persistido.

## Casos de uso (Application)

- **`CreateAppointmentUseCase`**: recebe `CreateAppointmentDTO` (tenantId vem do
  usuário autenticado, nunca do payload). Valida existência do `Student` (pertence ao
  mesmo tenant), monta `AppointmentPeriod` e `Appointment`, roda a checagem de conflito
  + persistência na mesma transação.
- **CRUD de `Student`**: cada use case recebe o `tenantId` do usuário autenticado
  (nunca do payload/URL) e delega ao `StudentRepositoryInterface`, que já opera sob o
  `TenantScope`.

## Infraestrutura

### Migrations
`tenants`, `users` (+ `tenant_id` FK), `students` (+ `tenant_id` FK), `appointments`
(+ `tenant_id`, `student_id` FKs, `type`, `date`, `start_time`, `end_time`, `status`).
Índice composto `(tenant_id, date)` em `appointments` para suportar o lock de conflito
com performance. `personal_access_tokens` (Sanctum, via publish padrão).

### Eloquent
`AppointmentModel` e `StudentModel` aplicam `TenantScope` via `booted()`. Repositórios
Eloquent traduzem Model ↔ Entity de domínio (nunca vazam o Model para a Application).

### HTTP
- `AppointmentController::store()` — único endpoint pedido nesta entrega.
- `StudentController` — `index/store/show/update/destroy` completo (necessário para o
  `<select>` de aluno no formulário React e porque foi definido como escopo desta
  entrega).
- `FormRequest` por endpoint de escrita: valida tipo, formato, tamanho máximo de cada
  campo, autoriza via `Gate`/policy simples (usuário autenticado = autorizado, já que
  isolamento de tenant é estrutural).
- Exceptions de domínio mapeadas em um `Handler`/`ExceptionRenderer` dedicado para JSON
  limpo (nunca stack trace), com status HTTP apropriado (404, 409, 422).
- Rotas em `routes/api.php`, prefixo `/api`, atrás de `auth:sanctum` + throttle.

## Frontend (`voiceHUB-web`)

- `src/types/scheduling.ts`: `Appointment`, `Student`, `AppointmentType`,
  `CreateAppointmentPayload`, tipos de erro de validação (422).
- `src/lib/apiClient.ts`: instância Axios configurada (baseURL via env, interceptor de
  token Sanctum).
- `src/hooks/useCreateAppointment.ts`: estados `idle | loading | success | error`,
  erros de campo (422) separados de erro de conflito (409) e erro genérico.
- `src/hooks/useStudents.ts`: busca lista de alunos do tenant para popular o `<select>`.
- `src/components/AppointmentForm.tsx`: componente funcional, Tailwind, campos Aluno
  (select), Data, Hora Início, Hora Fim, Tipo (Canto/Fono). Validação client-side
  educada (não substitui o backend), exibição de erros por campo e de conflito de
  horário.

## Testes

PHPUnit (padrão Laravel 11), `voiceHUB-api/tests/`:

- **Unit**: `AppointmentPeriod::overlaps()` isolado, casos de borda (adjacente não é
  conflito, sobreposição parcial, contida, idêntica).
- **Feature — Appointment**: criação válida (201); conflito de horário (409); conflito
  sob concorrência (duas requisições simultâneas ao mesmo slot — só uma vence, testado
  via processos/transações paralelas ou teste determinístico de lock); tipo inválido
  (422); campos ausentes/tamanho excedido (422); sem autenticação (401); tentativa de
  criar agendamento para `student_id` de outro tenant (404/403 — não pode vazar
  existência); payload com HTML/JS e SQLi clássico em campos texto (tratado por
  parametrização/validação).
- **Feature — Student**: CRUD básico + tentativa de acessar/editar/excluir `Student` de
  outro tenant (404/403, nunca 200 com dado alheio).

## Fora de escopo nesta entrega

`LessonMaterial` (materiais de aula), transições de status do Appointment
(completar/cancelar), multi-tenant-por-usuário, telas de login/cadastro, billing,
honeypots. O enum `AppointmentStatus` já contempla `COMPLETED`/`CANCELED` para não
travar essas adições futuras.
