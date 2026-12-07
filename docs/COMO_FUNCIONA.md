# Como o projeto funciona

Este documento explica a plataforma **Doações Demo**: o que ela faz, como as partes se comunicam e por que cada decisão foi tomada.

## 1. Visão geral

A pessoa escolhe uma ONG, define o valor da doação e paga por Pix ou cartão. O backend em Laravel cria a cobrança em um provedor de pagamento, avisa que parte do valor vai para a carteira da ONG (split) e acompanha o resultado, sem confiar no que o navegador informa.

O mesmo checkout também atende um modo loja, com catálogo, carrinho e pedidos de produtos. O modo é escolhido por `STORE_MODE` (`doacoes`, o padrão, ou `loja`).

O provedor é escolhido pela variável `PAYMENT_DRIVER`:

- **`simulated`:** imita um provedor real e demonstra todos os cenários sem conta e sem dinheiro.
- **`asaas`:** usa a API REST do ambiente de testes (sandbox) do Asaas.

## 2. Fluxo de uma doação

```mermaid
sequenceDiagram
    actor D as Doador
    participant L as Laravel
    participant B as MySQL
    participant P as Provedor
    participant O as Carteira da ONG

    D->>L: Escolhe a ONG e o valor
    L->>B: Confere se a ONG está ativa
    L->>L: Valida o valor (R$ 5 a R$ 5.000)
    L->>B: Salva a doação em transação
    L->>B: Reserva o pagamento
    L->>P: Cria a cobrança com split para a carteira da ONG
    P-->>L: ID, link e dados do Pix
    L->>B: Salva os dados da cobrança
    L-->>D: QR Code ou link
    D->>P: Paga
    P->>O: Repassa a parte da ONG
    P->>L: Webhook autenticado
    L->>B: Registra evento e atualiza status
    D->>L: Tela consulta o status
    L->>P: Consulta a cobrança
    L-->>D: Status atualizado
```

1. **Escolha:** a página inicial lista as ONGs ativas, com a meta e o valor já arrecadado.
2. **Valor:** o backend converte o valor para centavos e confere os limites de `config/store.php`. Um valor alterado no navegador passa pela mesma validação.
3. **Doação:** é salva como um pedido com `type = doacao`, ligado à ONG, com UUID, status `pending` e o primeiro registro no histórico.
4. **Cobrança:** o backend chama o provedor com o split. A chave de API nunca chega ao navegador.
5. **Pagamento:** o doador paga pelo QR Code ou na página do provedor.
6. **Repasse:** o próprio Asaas transfere a parte da ONG para a carteira dela. O dinheiro não passa pela conta da plataforma.
7. **Confirmação:** o status muda por webhook ou por consulta direta ao provedor. Só doações aprovadas entram no total arrecadado da ONG.

### Split

`PaymentService` monta o split a partir do `asaas_wallet_id` da ONG. O percentual da ONG é `100 - DONATION_PLATFORM_FEE_PERCENT`, então com `0` ela recebe tudo. O adaptador do Asaas só envia o split quando a carteira é um `walletId` válido (UUID); as carteiras de exemplo do seeder (`SIMULADA-*`) servem só para o provedor simulado. A carteira usada fica gravada em `payments.split_wallet_id` e aparece na tela da doação.

### Modo loja

No modo loja, o fluxo muda só no começo:

1. **Seleção:** o carrinho guarda apenas produto e quantidade na sessão. "Comprar agora" leva um único produto ao checkout sem mexer no carrinho.
2. **Cálculo:** o backend busca os preços no banco. Um preço alterado no navegador é ignorado.
3. **Pedido:** pedido, itens e histórico são salvos em uma transação.

Daí em diante (cobrança, webhook, consulta e status) é o mesmo código das doações, sem split.

## 3. Organização do código

| Arquivo ou pasta | Responsabilidade |
|---|---|
| `routes/web.php` e `routes/api.php` | Rotas das telas e da API |
| `app/Http/Controllers` | Recebem as requisições e devolvem as respostas |
| `app/Http/Controllers/DonationController.php` | Telas e formulário de doação |
| `app/Services/OrderService.php` | Cria doações e pedidos e calcula totais |
| `app/Services/Payments/PaymentService.php` | Checkout, split, consulta, webhook e mudança de status |
| `app/Services/Payments/PaymentGateway.php` | Contrato que todo provedor implementa |
| `SimulatedPaymentGateway.php` e `AsaasPaymentGateway.php` | Integração com cada provedor |
| `PaymentStatus.php` | Transições de status permitidas |
| `app/Models` | Tabelas do banco como classes Eloquent |
| `resources/views` | Telas em Blade e Bootstrap |
| `config/payments.php` e `config/store.php` | Configuração lida do `.env` |
| `app/Support/StoreMode.php` | Diz se a plataforma está no modo doações ou loja |
| `app/Support/PixPayload.php` | Diz se um Pix é falso (simulador) ou um BR Code real da API |
| `app/Testing/CheckoutScenarios.php` | Cenários usados pelo PHPUnit e pela página de testes |
| `app/Http/Controllers/Dev` | Página de testes e painel de logs |

### Padrões de projeto

- **Strategy:** os provedores implementam o mesmo contrato, então a regra de negócio funciona com qualquer um.
- **Factory:** `PaymentServiceProvider` escolhe a implementação pela configuração.
- **Injeção de dependência:** o Laravel entrega o provedor correto aos controllers e serviços.
- **Service Layer:** os controllers só recebem e respondem, e as decisões ficam nos serviços.
- **Máquina de estados:** define quais mudanças de status são permitidas.

Para adicionar outro provedor, basta criar uma classe que implemente `PaymentGateway` e registrá-la em `PaymentServiceProvider`.

## 4. Banco de dados

```mermaid
erDiagram
    organizations ||--o{ orders : recebe
    products ||--o{ order_items : compoe
    orders ||--o{ order_items : possui
    orders ||--o| payments : gera
    orders ||--o{ order_status_histories : registra

    organizations { bigint id PK
      string name
      string cause
      string image_path
      string asaas_wallet_id
      bigint goal_cents
      bool active }
    products { bigint id PK
      string name
      string image_path
      bigint price_cents
      bool active }
    orders { bigint id PK
      uuid public_id
      string type
      bigint organization_id FK
      string buyer_name
      string buyer_email
      bigint total_cents
      string status }
    order_items { bigint id PK
      bigint order_id FK
      bigint product_id FK
      int quantity
      bigint unit_price_cents }
    payments { bigint id PK
      bigint order_id FK
      string provider
      string external_id
      string method
      bigint amount_cents
      string status
      string provider_status
      string status_detail
      string split_wallet_id
      date due_date
      timestamp paid_at }
    order_status_histories { bigint id PK
      bigint order_id FK
      string from_status
      string to_status
      string source }
    payment_events { bigint id PK
      string provider
      string event_id
      string type
      string result }
```

- **Doação é um pedido:** um pedido com `type = doacao` não tem itens; aponta para a ONG em `organization_id`. Assim doação e compra usam o mesmo pagamento, webhook e histórico.
- **Arrecadado:** o valor arrecadado de cada ONG é a soma das doações aprovadas, calculada no banco.
- **Dinheiro em centavos:** valores são inteiros, pois ponto flutuante causa erros de arredondamento.
- **Preço histórico:** no modo loja, `order_items` guarda o preço da compra, mesmo que o produto mude depois.
- **Uma cobrança por pedido:** a chave única em `payments.order_id` impede cobranças duplicadas.
- **Evento único:** a chave única `(provider, event_id)` impede processar o mesmo evento duas vezes.
- **Situação do pagamento:** `payments` guarda o status da plataforma (`status`) e o status original do provedor (`provider_status`, por exemplo `RECEIVED`), uma frase explicando a última mudança (`status_detail`), o valor cobrado, o vencimento, a data do pagamento e a carteira do repasse (`split_wallet_id`).

## 5. Status do pagamento

```mermaid
stateDiagram-v2
    [*] --> pending
    pending --> approved
    pending --> rejected
    pending --> expired
    pending --> cancelled
    rejected --> approved
    rejected --> expired
    rejected --> cancelled
    expired --> approved
    expired --> cancelled
    approved --> cancelled
```

Webhooks podem chegar fora de ordem. Por isso, um aviso de recusa que chega depois da aprovação é ignorado. Uma doação ou pedido só vira `approved` se o valor informado pelo provedor for igual ao total registrado.

## 6. Webhook e idempotência

Webhook é uma chamada que o provedor faz ao nosso sistema para avisar que algo mudou. O tratamento segue esta ordem:

1. Confere o token do cabeçalho com comparação em tempo constante. Se estiver errado, responde `401`.
2. Valida o formato do evento.
3. Abre uma transação e tenta registrar o ID do evento.
4. Se o evento já existe, responde `200` com `duplicado: true` e não altera nada.
5. Se é novo, aplica a mudança de status e grava o histórico.
6. Grava o resultado em `payment_events.result`: `aplicado`, `ignorado` (transição proibida ou status igual), `sem_pagamento` ou `outro_dominio`.
7. Só responde `200` depois de salvar. Em caso de erro, o provedor pode reenviar.

Todo webhook gera uma linha `Webhook recebido` no log, visível no painel `/dev/logs`. A tela de pagamento simulado entrega o evento pelo **mesmo** `WebhookController` do endpoint real, com o token no cabeçalho, em vez de chamar o serviço diretamente.

Revisão feita no webhook:

- O corpo é lido como JSON bruto; um corpo que não é JSON válido responde `400`.
- Webhook para provedor inativo, sem token ou com formato inválido gera aviso no log.
- A rota tem limite próprio (`throttle:300,1`), maior que o da API, porque o provedor pode reenviar em rajadas.
- O resultado de cada evento fica gravado para auditoria.

Se um webhook se perder, a tela da doação consulta o provedor periodicamente e corrige o status. A consulta só é feita quando o pagamento foi criado pelo provedor que está ativo.

## 7. Segurança e tratamento de falhas

| Risco | Proteção |
|---|---|
| Doador altera o valor ou o preço | Valor validado e total calculado no backend |
| Doação para ONG desativada | ONG conferida antes de criar a doação |
| Doador finge que pagou | A tela de retorno não altera o status |
| Webhook falso | Token validado no backend |
| Evento reenviado | Registro único por evento |
| Repasse para carteira errada | Carteira lida do cadastro da ONG no banco, nunca do formulário |
| Vazamento de chaves | `.env` fora do Git e chaves só no backend |
| Dados de cartão | Digitados apenas no ambiente do provedor |
| CPF | Repassado ao provedor, sem ser salvo no banco |
| Injeção de SQL | Eloquent e consultas parametrizadas |
| Formulário forjado | Proteção CSRF do Laravel |
| Excesso de requisições | Limite por rota (`throttle`) |
| Provedor lento ou fora do ar | Timeout, mensagem de erro e nova tentativa em consultas |
| Limite do provedor (429) | Espera e repetição em consultas |
| Cobrança duplicada após timeout | `POST` não é repetido e cobranças existentes são reaproveitadas |

## 8. Ferramentas de teste e acompanhamento

- **Página de testes (`/dev/testes`):** roda no navegador os cenários do `CheckoutFlowTest`, incluindo a doação com split. A lógica fica em `app/Testing/CheckoutScenarios.php`, usada pela página e pelo PHPUnit. Cada cenário roda dentro de uma transação que é desfeita no final.
- **Painel de logs (`/dev/logs`):** ambiente, doações e pedidos, webhooks, histórico de status e o `laravel.log`, atualizados a cada 3 segundos.
- **Verificação do Pix:** `PixPayload` lê o código no formato EMV, confere o domínio `br.gov.bcb.pix` e recalcula o CRC16-CCITT. Assim a tela sabe se o Pix é falso (simulador), real (API) ou adulterado.

## 9. O que foi completado em relação à base

A base em Laravel trazia catálogo, carrinho, pedido e pagamento simulado. Foram acrescentados:

- Plataforma de doações para ONGs, com meta, valor arrecadado e repasse por split do Asaas.
- Escolha entre Pix e cartão, com QR Code e código copia e cola.
- Adaptador do Asaas e contrato de provedor ampliado.
- Webhook autenticado com idempotência e histórico de status.
- Consulta ao provedor com atualização automática da tela.
- API REST para uso no Postman, incluindo ONGs e doações.
- Chamada ao provedor fora da transação do banco e tratamento de falhas.
- Testes automatizados.
- No modo loja: "Adicionar ao carrinho" sem sair da página, "Comprar agora" direto para o checkout e busca de produtos com fotos.
- Situação do pagamento detalhada no banco e na tela da doação.
- Verificação de Pix falso ou real e página de testes no navegador.
- Painel de logs.
- HTTPS documentado.

## 10. Como demonstrar

1. Na página inicial, escolha uma ONG e faça uma doação por Pix.
2. Mostre a carteira do repasse e o Pix falso (simulador) na tela da doação.
3. Na tela simulada, escolha **Normal** e **Simular aprovação**. Volte à página inicial e mostre o arrecadado aumentando.
4. Em outra doação, escolha **Duplicada** e mostre que a segunda entrega foi ignorada.
5. Em outra doação, escolha **Perdida** e mostre o histórico com origem `consulta`.
6. No Postman, envie o webhook sem token e mostre o erro `401`.
7. Em Ferramentas, abra **Testes** e clique em **Rodar todos**.
8. Deixe o **painel de logs** aberto ao lado durante a doação para mostrar os eventos chegando.
9. Troque para o **modo loja** e faça uma compra pelo carrinho.
10. Rode `php artisan test`.

## 11. Limitações

- O Pix foi testado no sandbox do Asaas. Para o split real, é preciso criar subcontas no sandbox e cadastrar o `walletId` delas nas ONGs.
- O HTTPS está preparado (veja `docs/HTTPS.md`), mas a execução padrão pelo `artisan serve` é HTTP.
- Em produção, ainda seria necessária uma área administrativa com login para cadastrar ONGs.
