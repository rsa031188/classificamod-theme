# ClassificaMod Payments

Plugin independente de ledger de pagamentos e contrato de webhook.

## Dependências
Não cobra ou confirma pagamentos sem um gateway externo configurado. Consome a classe pública `ClassificaMod_Accounts_Plan_Contract::get_entitlement()` apenas em integrações de plugins e nunca usa redirect ou metadados legados como confirmação.

## Funcional
- Criação autenticada de transação pendente derivada de `account_plan` publicado.
- Shortcode `[cm_payment_checkout]` cria transações com preço definido no servidor; `[cm_payment_history]` e o mesmo checkout mostram somente as transações do usuário atual.
- Amount e currency são definidos pelo servidor; cliente não envia preço.
- Webhook HMAC-SHA256 com segredo configurado; exige `reference`, `event_id`, `amount`, `currency` e status.
- Rejeita mismatch de amount/currency e transições após estado terminal.
- Idempotência persistente por `event_id` em `{$wpdb->prefix}cm_payment_events`; atualizações de estado são atômicas e eventos anteriores são migrados ao atualizar o plugin.
- Uma repetição do evento confirmado tenta novamente ativar o entitlement se a atualização anterior falhou; uma repetição de reembolso tenta novamente revogá-lo.
- Registros transacionais em `{$wpdb->prefix}cm_payments`.
- Nenhum gateway real é ativado por padrão.
- Um webhook confirmado ativa o entitlement Accounts; `confirmed` pode transicionar para `refunded`, que revoga apenas o entitlement vinculado à referência da transação. Não há ação administrativa para forjar confirmação.
- O painel administrativo apresenta os últimos 100 registros; a configuração do segredo não o revela novamente.

## Limites
Stripe, PayPal e Mollie permanecem desativados. O webhook usa `X-ClassificaMod-Signature` com HMAC-SHA256 hexadecimal do corpo JSON, que deve incluir `reference`, `event_id`, `amount`, `currency` e `status` (`confirmed`, `failed`, `refunded`, `cancelled`). `pending` pode tornar-se `confirmed`, `failed` ou `cancelled`; somente `confirmed` pode tornar-se `refunded`. Preços e status são definidos pelo servidor e pela assinatura da integração confiável. Configurar um segredo, sozinho, não integra um provedor nem coleta dinheiro.
