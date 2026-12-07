# Doações Demo

Plataforma de doações para ONGs feita em PHP com Laravel 12, MySQL e Bootstrap 5. A pessoa escolhe uma ONG, define o valor e paga por Pix ou cartão. O sistema gera a cobrança, acompanha o status do pagamento sem confiar na tela de retorno e manda o valor direto para a conta da ONG (split do Asaas).

Na demonstração usamos um provedor simulado, sem conta e sem dinheiro de verdade. A integração com o Asaas (sandbox) também está pronta e é ativada pela configuração. Além das doações, o sistema tem um modo loja, com catálogo de produtos e carrinho, que usa o mesmo checkout.

Documentação complementar:

- [docs/COMO_FUNCIONA.md](docs/COMO_FUNCIONA.md): fluxo, banco de dados, status e decisões do projeto
- [docs/HTTPS.md](docs/HTTPS.md): como rodar em HTTPS

## Como rodar

Requisitos: PHP 8.2+, Composer e MySQL ou MariaDB. O XAMPP já traz PHP e MySQL.

### No computador onde o projeto já está instalado

1. Abra o XAMPP e clique em Start no MySQL.
2. Dê dois cliques em `iniciar.bat`.
3. O site abre em <http://127.0.0.1:8000>. Deixe a janela preta aberta enquanto estiver usando.

### Em outro computador

1. Baixe o projeto (Code > Download ZIP) e extraia.
2. Inicie o MySQL e crie um banco chamado `checkout_laravel`.
3. Na pasta do projeto, rode:

```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

4. Acesse <http://127.0.0.1:8000>.

O `composer install` também cria as pastas de `storage` e `bootstrap/cache` que o Laravel precisa.

Também dá para criar o banco importando `database/schema.sql` no phpMyAdmin. Nesse caso, no lugar do `migrate --seed`, rode só `php artisan db:seed` para cadastrar as ONGs e os produtos.

Se o Composer reclamar da extensão `zip` no XAMPP, abra `C:\xampp\php\php.ini`, troque `;extension=zip` por `extension=zip` e rode `composer install` de novo.

Para testar webhooks pelo Postman, preencha `PAYMENT_WEBHOOK_TOKEN` no `.env` com um texto sem espaços, de 32 a 255 caracteres.

## Como testar

### Doação

1. A página inicial lista as ONGs com a causa, a descrição e quanto já foi arrecadado da meta.
2. Clique em "Doar" em uma delas.
3. Escolha um dos valores sugeridos (R$ 10, R$ 25, R$ 50 ou R$ 100) ou digite outro, entre R$ 5 e R$ 5.000.
4. Preencha nome, e-mail e o CPF de teste `529.982.247-25`.
5. Escolha Pix. A doação mostra o QR Code, o código copia e cola, a situação do pagamento e a carteira da ONG que recebe o repasse.
6. Clique em "Continuar para pagamento de teste" e experimente:
   - Normal + Aprovação: o webhook aprova a doação.
   - Duplicada + Aprovação: a segunda entrega é ignorada (RF07).
   - Perdida + Aprovação: o sistema descobre o status consultando o provedor.
   - Recusa, Expirar e Cancelar: mostram os outros status (RF06).
7. No histórico da doação aparece de onde veio cada mudança.
8. Volte para a página inicial: o valor arrecadado da ONG aumentou.
9. No Postman, importe `docs/postman_collection.json` e envie o webhook sem token para ver o `401`.

### Modo loja

Em Ferramentas, escolha "Modo loja" (ou use `STORE_MODE=loja` no `.env`).

1. Use a busca no topo. As sugestões aparecem com a foto do produto.
2. "Adicionar ao carrinho" coloca o produto no carrinho e a página continua a mesma.
3. "Comprar agora" vai direto para o checkout só com aquele produto. O carrinho não é alterado.
4. No carrinho, altere as quantidades e clique em "Finalizar compra".
5. O pagamento segue igual ao da doação.

### Menu Ferramentas

Fora de produção, a barra de navegação tem o menu "Ferramentas":

- Testes (`/dev/testes`): roda no navegador os mesmos cenários do `tests/Feature/CheckoutFlowTest.php`, mostrando cada passo e o resultado. Cada cenário é desfeito no final. Para ver os dados no painel de logs, marque "Manter dados no banco".
- Logs (`/dev/logs`): doações e pedidos, webhooks recebidos, mudanças de status e as últimas linhas do `storage/logs/laravel.log`. Atualiza a cada 3 segundos.
- Modo doações / Modo loja: troca o modo sem mexer no `.env`.

As duas primeiras abrem em outra aba. Com `APP_ENV=production` essas páginas não existem.

### Pix falso ou Pix da API

Na tela do pagamento, o sistema confere o código Pix:

- Pix falso (simulador): o código começa com `PIX-SIMULADO-` e não é um BR Code, então não pode ser pago em nenhum banco. Só nesse caso aparecem os botões de simulação.
- Pix real da API: o código segue o padrão BR Code do Banco Central (formato EMV, domínio `br.gov.bcb.pix` e CRC16 correto). O sistema não deixa aprovar esse pagamento manualmente.
- Pix inválido: qualquer outro texto, inclusive um BR Code com o CRC alterado.

## Repasse para as ONGs

Cada ONG tem um `asaas_wallet_id`, o identificador da carteira dela no Asaas. Quando a doação é criada, a cobrança vai com um split: o Asaas recebe o pagamento e já transfere a parte da ONG para essa carteira. O dinheiro não passa pela conta da plataforma.

`DONATION_PLATFORM_FEE_PERCENT` define quanto a plataforma fica de cada doação. Com `0`, a ONG recebe 100%. O split só é enviado ao Asaas quando a carteira é um `walletId` válido. As carteiras do seeder (`SIMULADA-*`) são de exemplo e servem só para o provedor simulado.

## Usando o Asaas sandbox

1. Crie uma conta em <https://sandbox.asaas.com> e gere uma chave de API.
2. No `.env`, defina `PAYMENT_DRIVER=asaas`, `ASAAS_API_KEY` e `PAYMENT_WEBHOOK_TOKEN`.
3. Rode `php artisan config:clear`.
4. Para receber webhooks no computador, exponha a porta 8000 com um túnel (ngrok, por exemplo). Veja [docs/HTTPS.md](docs/HTTPS.md).
5. No painel do Asaas, cadastre `https://SEU-TUNEL/api/webhooks/asaas` com o mesmo token.
6. Para o split real, crie subcontas no sandbox e coloque o `walletId` delas nas ONGs.

Sem o túnel, o status continua sendo atualizado pela consulta à API. O Pix exige uma chave cadastrada na conta.

## Estrutura do projeto

| Pasta | Conteúdo |
|---|---|
| `app/Http/Controllers` | Telas, API REST, webhook, simulação e ferramentas |
| `app/Models` | Entidades Eloquent |
| `app/Services` | Regras de doações, pedidos e pagamentos |
| `app/Services/Payments` | Contrato e adaptadores dos provedores |
| `app/Support` | Dinheiro, verificação do Pix, leitor de log e modo da plataforma |
| `app/Testing` | Cenários usados pelo PHPUnit e pela página de testes |
| `database/migrations` | Esquema do banco |
| `database/schema.sql` | Script SQL de criação do banco |
| `database/seeders` | ONGs e produtos de exemplo |
| `resources/views` | Telas em Blade |
| `public/css`, `public/js` e `public/img` | Estilos, scripts e imagens |
| `routes` | Rotas web e API |
| `tests` | Testes automatizados |

## API REST

| Método | Rota | Função |
|---|---|---|
| GET | `/api/ongs` | Lista ONGs ativas |
| POST | `/api/doacoes` | Cria uma doação (o pagamento segue por `/api/pedidos/{id}/checkout`) |
| GET | `/api/produtos` | Lista produtos ativos, com foto. `?busca=` filtra por nome ou descrição |
| POST | `/api/pedidos/cotacao` | Calcula subtotal e total |
| POST | `/api/pedidos` | Cria pedido |
| GET | `/api/pedidos/{id}` | Consulta doação ou pedido, com histórico |
| POST | `/api/pedidos/{id}/checkout` | Cria a cobrança |
| POST | `/api/pedidos/{id}/sincronizar` | Consulta o status no provedor |
| POST | `/api/webhooks/{provedor}` | Recebe eventos autenticados |

O campo `pagamento` da resposta traz: `valor_centavos`, `status`, `status_provedor` (status original do provedor, como `RECEIVED`), `detalhe`, `vencimento`, `pago_em`, `repasse_carteira` e `pix_origem` (`simulado`, `api` ou `invalido`).

## Requisitos atendidos

| Requisito | Como foi atendido |
|---|---|
| RF01 | Lista de ONGs e, no modo loja, catálogo com busca e carrinho |
| RF02 | Valores e totais validados e calculados no backend |
| RF03 | Doação e pedido identificados por UUID |
| RF04 | Pix e cartão |
| RF05 | QR Code, copia e cola e link de pagamento |
| RF06 | Status por webhook e por consulta |
| RF07 | Chave única por evento, dentro de transação |

## Testes

```bash
php artisan test
```

Os testes usam SQLite em memória e não mexem no MySQL. A suíte também foi rodada no MySQL do XAMPP, em um banco separado, e passou.

## Limitações

- O Pix foi testado no sandbox do Asaas, mas o split real precisa de subcontas criadas no sandbox.
- O `iniciar.bat` roda em HTTP, porque o `artisan serve` não tem HTTPS. A configuração para HTTPS está em [docs/HTTPS.md](docs/HTTPS.md).
- Ainda falta uma área administrativa com login para cadastrar ONGs.
