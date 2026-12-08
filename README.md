# Importação em massa (bulkinjection)

Plugin para GLPI 11 que importa dados em massa a partir de planilhas (CSV, XLSX, XLS e ODS), no mesmo
fluxo do Data Injection: **modelo → mapeamento → validação → importação**.

## Fluxo

1. **Ferramentas → Importação em massa → Gerenciamento de modelos → Novo modelo**
   O mapeamento é feito dentro do modelo.
2. Aba **Mapeamento**: envie um arquivo de exemplo; o cabeçalho define as colunas. Para cada coluna escolha
   a **tabela** (item principal ou uma tabela relacionada), o **campo** e se é **campo de ligação**
   (usado para achar itens já existentes).
3. Aba **Informações adicionais** (opcional): valores fixos aplicados a toda linha (status, localização, entidade…).
4. Aba **Validação**: valida o modelo. Só modelos validados aparecem na importação.
5. **Importação de dados**: escolha o modelo, envie o arquivo e inicie. Há modo **simulação** (roda as regras
   reais do GLPI e desfaz tudo). O log completo e as linhas com problema são exportáveis em CSV.

## O que importa

- Qualquer item da lista do `Registry` (ativos, gestão, usuários, grupos, entidades, listas, tipos/modelos,
  componentes) e os **ativos personalizados** (definições de ativos) com seu tipo e modelo.
  Os campos vêm das colunas reais da tabela do item.
- Tabelas relacionadas (coluna "Tabelas"): informações financeiras (Infocom), porta de rede (com IP e VLAN),
  contrato, software instalado (cria software/versão, aplica o dicionário), licença, sistema operacional,
  máquina virtual, nota, e-mail/grupo/perfil de usuário, fornecedor de contato/contrato.
- Valores referenciados (fabricante, localização, status, fornecedor, contrato, usuário, grupo, budget…) são achados
  pelo nome e, se o modelo permitir ("criação de listas"), **criados automaticamente** apenas com o nome (listas
  simples e árvores como `Matriz > TI` pela importação do próprio GLPI). Usuários são achados por login ou e-mail.
  A entidade nunca é criada. Sem permissão de criação, ou se o GLPI recusar, a linha dá erro com o motivo.
- **Ativos personalizados**: os campos personalizados da definição (texto, número, data, data/hora, sim/não,
  lista, texto longo, URL) aparecem no mapeamento como `custom_<nome>`. O campo Número segue o passo definido na
  definição (passo 1 = inteiro, regra do GLPI).

## Desempenho

Medido no lab (GLPI 11.0.9, MariaDB local): ~177 linhas/s criando e ~950 linhas/s sem mudanças, com 3.000 linhas.
O upload de um XLSX de 3.000 linhas leva ~1 s (conversão única) e a leitura deixa de crescer com o tamanho do arquivo.
Cada lote roda numa transação e dura até ~3 s; uma falha inesperada desfaz o lote inteiro e permite retomar na mesma linha.
Linhas com erro de dados (data inválida etc.) só são relatadas, sem desfazer o lote.

## Opções do modelo

Permitir criação / atualização de linhas · criar listas inexistentes · atualizar campos já preenchidos ·
formato de data e de decimais · substituir ou acrescentar texto multilinha · unicidade da porta de rede ·
modelo privado · cabeçalho presente e delimitador do CSV.

## Estender (outros plugins)

```php
// setup.php do outro plugin
$PLUGIN_HOOKS['bulkinjection_populate']['meuplugin'] = 'plugin_meuplugin_bulkinjection_populate';

// hook.php
function plugin_meuplugin_bulkinjection_populate(): void
{
    \GlpiPlugin\Bulkinjection\Registry::register('Meu grupo', \GlpiPlugin\Meuplugin\MeuItem::class);
    \GlpiPlugin\Bulkinjection\Related\RelatedRegistry::register(new MinhaRelacao()); // implements RelatedInterface
}
```

## Limitações conhecidas

- Integração com o plugin **Fields** (campos de containers) ainda não existe.
- Itens criados automaticamente só recebem o nome: se o GLPI exigir mais campos (ex.: licença de software exige
  o software), a linha dá erro e o item deve ser criado antes.
- Campos personalizados do tipo "lista de múltiplos valores" e do tipo "raw" não são importáveis.
- Dispositivos (processador, memória…) ligados ao item não são importados.
- Só funciona no **GLPI 11** (11.0.x). Não há suporte ao GLPI 10.
- Usuários: senha, tipo de autenticação, ativo/inativo, perfil e entidade padrão e datas de validade **não** são
  importáveis; gerencie-os pelo GLPI. Perfis são atribuídos pela tabela relacionada "Autorizações", e só os que
  o usuário logado pode conceder.
- Cada item é criado/atualizado com os direitos do usuário que importa (entidade, tipo, regras do GLPI): linhas
  sem permissão dão erro.
- Limites de upload: 20 MB, 100.000 linhas e 256 MB descompactados (XLSX/ODS).
- Nos CSV de log/erros e na planilha modelo, células que começam com `=`, `@` ou `+`/`-` seguidos de texto ganham
  um `'` inicial (evita fórmulas no Excel). Ao reimportar o arquivo de erros, remova-o.

## Desenvolvimento

GLPI ≥ 11.0, PHP ≥ 8.2. XLSX usa o PhpSpreadsheet que já vem no GLPI. Traduções em `locales/` (`pt_BR`).

O comportamento que depende do GLPI (direitos, entidades, hooks) deve ser validado numa instância real.
Lógica do lote de importação em `src/ImportRunner.php`.
