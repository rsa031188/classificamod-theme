# ClassificaMod Verification

Fluxo real de aplicação e moderação administrativa de confiança.

## Funcional
- aplicação autenticada com evidência textual verificada pela equipe;
- shortcode `[cm_verification]` para enviar uma aplicação e acompanhar seu status privado;
- estados `pending`, `needs_review`, `approved`, `rejected`;
- registro do moderador e timestamps;
- consulta do próprio estado sem expor evidências;
- badge público mínimo em `GET /badge/{user_id}` somente quando status é `approved`;
- tabela própria e painel administrativo com leitura privada da evidência, nota interna e ações de aprovação/rejeição/revisão.

## Segurança e limites
Nenhum pagamento concede automaticamente selo. Esta versão aceita apenas evidência textual administrativa e não implementa upload documental. O badge público informa apenas se o selo foi aprovado, sem expor estados de aplicação. Não há armazenamento privado de documentos, backend externo ou OCR integrado; não alegue verificação documental. Upload pode ser ativado apenas por implementação posterior com armazenamento privado e controle de acesso.
