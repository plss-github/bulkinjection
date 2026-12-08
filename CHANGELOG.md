# Changelog

## 1.0.1 — segurança e robustez
- **Segurança:** os direitos do tipo (criar/atualizar) são validados em toda requisição de lote, não só na primeira. Cada item é criado/atualizado com a checagem de direitos do GLPI (`can()`), inclusive os registros relacionados (perfis, porta de rede, software, vínculos…).
- **Segurança:** a atribuição de perfis a usuários exige o direito de criar autorizações, acesso à entidade de destino e que o perfil não tenha mais direitos que o usuário logado.
- **Segurança:** modelos privados só podem ser vistos, editados ou removidos pelo dono; o dono de um modelo não muda por edição.
- **Segurança:** o modelo e a entidade do job são revalidados a cada lote; células que começam com `=`, `@` etc. são neutralizadas nos CSV de log/erros e no modelo de planilha (CSV e XLSX); mensagens internas vão para o log `bulkinjection` e não para a tela.
- **Mudança:** os campos de autenticação e privilégio de **Usuário** (senha, tipo de autenticação, ativo, perfil e entidade padrão, datas de validade) deixaram de ser importáveis. Modelos que os usavam ficam inválidos até remapear.
- Células neutralizadas ganham um `'` no início nos CSV de log/erros: ao reimportar o arquivo de erros, remova-o.
- Limites de upload: 20 MB, 100.000 linhas e 256 MB descompactados (XLSX/ODS), verificados antes da conversão.
- A linha é reportada como "sem alteração" quando o GLPI descarta silenciosamente os campos enviados.
- JS/CSS carregados só nas páginas do plugin; limpeza de uploads antigos no máximo uma vez por hora; a desinstalação remove os arquivos enviados.
- Lógica do lote movida para `ImportRunner`.

## 1.0.0
- Plugin renomeado de `sheetimport` para `bulkinjection` (pasta, namespace, tabelas `glpi_plugin_bulkinjection_*`, hook `bulkinjection_populate`). Não há migração: desinstale a versão antiga antes de instalar.
- Campo de ligação agora é obrigatório em todos os modelos (também só de inclusão). Sem ele o plugin não tinha como detectar duplicados e recriava os itens a cada importação.

## 0.5.3
- Autor: Matheus Schmidt, Pellissari.

## 0.5.2
- Nome do plugin: "Importação em massa" ("Bulk import" no original).

## 0.5.1
- Integração com o plugin More Fields: coluna "Tabelas → More Fields" com um campo por definição ativa do item (listas e itens do GLPI por nome, múltipla escolha separada por `|`, Sim/Não, datas `AAAA-MM-DD`). Célula vazia não apaga valor.
- `tests/cenarios/`: planilhas de exemplo dos modelos de teste.

## 0.5.0 — melhorias visuais
- Etapa de prévia antes de importar: arquivo, modelo, comportamento, aviso de colunas fora de ordem e primeiras linhas com o destino de cada coluna.
- Tela de resultados: cartões (criados/atualizados/sem alteração/ignorados/erros), filtro "somente problemas", links para os itens, velocidade e tempo restante, exportação do log e impressão.
- Aba Mapeamento: coluna de exemplo, aviso do que falta para validar, campos pesquisáveis (select2) e download da planilha modelo (XLSX/CSV).
- Aba Validação com checklist; envio de arquivo com área de arrastar e soltar e resumo do modelo.
- Cores trocadas por classes do tema (modo escuro).

## 0.4.0 — desempenho
- Planilhas (xlsx/xls/ods) são convertidas em CSV uma única vez, no upload; os lotes leem CSV.
- Uma transação por lote (a gravação no GLPI fica ~2,4x mais rápida); a simulação continua desfeita por rollback.
- Lotes por tempo (~3 s) em vez de 25 linhas fixas; total de linhas guardado no job; leitura do CSV a partir do
  byte onde o lote anterior parou; a sessão é liberada durante o lote (outras abas do GLPI não travam).
- Botão "Retomar a importação" quando um lote falha (o lote falho é desfeito por inteiro).

## 0.3.1
- Campos personalizados das definições de ativos (`custom_*`).
- Criação automática de itens inexistentes (fornecedor, contrato, usuário, grupo…) quando o modelo permite.
- Proteção contra campo desconhecido no mapeamento.

## 0.3.0
- Tabelas relacionadas: Infocom, porta de rede (IP/VLAN), contrato, software, licença, SO, VM, nota,
  e-mail/grupo/perfil de usuário, fornecedor de contato e de contrato.
- Aba "Informações adicionais" (valores fixos por modelo).
- Modelos privados, unicidade de porta de rede, substituir/acrescentar texto multilinha.
- Validação de MAC, IP e e-mail; senha de usuário.
- Log completo em CSV e impressão/PDF; hook `bulkinjection_populate` para outros plugins.

## 0.2.0
- Fluxo igual ao Data Injection (abas Mapeamento e Validação, tela de importação por modelo).
- Ativos personalizados (definições de ativos).

## 0.1.0
- Primeira versão: CSV/XLSX, motor genérico por colunas, simulação.
