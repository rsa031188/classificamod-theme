# ClassificaMod Verification

Fluxo real de aplicação e moderação administrativa de confiança.

## Funcional
- aplicação autenticada com evidência textual verificada pela equipe;
- estados `pending`, `needs_review`, `approved`, `rejected`;
- registro do moderador e timestamps;
- consulta do próprio estado sem expor evidências;
- tabela própria e painel administrativo.

## Segurança e limites
Nenhum pagamento concede automaticamente selo. Documentos não são implementados como uploads públicos: a implementação aceitaria evidência textual nesta versão. Upload de documento precisa de armazenamento privado, controle por usuário/moderador e varredura antes de ativação. Não há backend externo ou OCR integrado.
