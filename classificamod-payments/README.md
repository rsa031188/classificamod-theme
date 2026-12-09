# ClassificaMod Payments

Plugin independente de ledger de pagamentos e contrato de webhook.

## Dependências
Não cobra ou confirma pagamentos sem um gateway externo configurado. Consome a classe pública `ClassificaMod_Accounts_Plan_Contract::get_entitlement()` apenas em integrações de plugins e nunca usa redirect ou metadados legados como confirmação.

## Funcional
- Criação autenticada de transação pendente derivada de `account_plan` publicado.
- Amount e currency são definidos pelo servidor; cliente não envia preço.
- Webhook HMAC-SHA256 com segredo configurado; exige `reference`, `event_id`, `amount`, `currency` e status.
- Rejeita mismatch de amount/currency e transições após estado terminal.
- Idempotência por `event_id` e por referência.
- Tabela própria `{$wpdb->prefix}cm_payments`.
- Nenhum gateway real é ativado por padrão.

## Limites
Stripe, PayPal e Mollie permanecem desativados. O webhook usa o header `X-ClassificaMod-Signature` e JSON com `reference` e `status` (`confirmed`, `failed`, `refunded`, `cancelled`). Preços e status são definidos pelo servidor e a tabela.
