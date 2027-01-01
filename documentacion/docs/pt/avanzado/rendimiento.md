# Desempenho com muitos dados e muitos usuários

Esta página diz o que esperar do Ragnos com tabelas de um milhão de registros e com [muitas pessoas ao mesmo tempo](#muitas-pessoas-ao-mesmo-tempo), o que ele faz por você e o que cabe a você decidir.

## Quanto demora

Medições com a demo Classicmodels ampliada para um milhão de clientes, um milhão de pedidos, um milhão de pagamentos e dois milhões de itens, em uma máquina de 4 núcleos e 15 GB de memória. É o tempo completo da requisição, sem acrescentar nenhum índice aos que a demo traz. Nas ordenações e nas buscas, o MariaDB trabalhou com 2 GB de memória para dados (veja [Memória do banco de dados](#memoria-do-banco-de-dados)). Tome-as como ordem de grandeza: o seu servidor e os seus dados darão outras.

| Operação | MariaDB 10.11 | PostgreSQL 16 |
|---|---|---|
| Primeira página de uma listagem | 0,3 a 0,7 s | 0,1 a 0,2 s |
| Última página (registro 1.000.000) | 0,5 a 0,8 s | 0,2 a 1,3 s |
| Filtrar por status ou por data | 0,5 a 0,7 s | 0,2 s |
| Ordenar pelo texto de uma relação (`addSearch`) | 1 a 4 s | 0,3 a 1 s |
| Buscar um texto em clientes, em todas as colunas | 2 s | 0,3 a 0,5 s |
| Buscar um número em pedidos, com um total calculado | 2 a 4 s | 2 s |
| O mesmo número, só na sua coluna | 0,5 s | 0,7 s |

As duas buscas gerais do PostgreSQL foram medidas depois, no PostgreSQL 18 e com os mesmos dados; em tabelas muito grandes, os [índices de trigramas](postgresql.md#10-desempenho-e-indices) as aceleram ainda mais. O SQLite também foi medido depois, em outra máquina: seus tempos estão em [Quantos dados ele aguenta?](sqlite.md#quantos-dados-ele-aguenta).

O relatório avançado e as importações foram medidos no MariaDB:

| Operação | Tempo |
|---|---|
| Relatório avançado de 19.484 linhas | 2,6 s |
| Passar esse relatório para o Excel | 2,2 s |
| Validar um arquivo de 5.000 linhas | 5 s |
| Importar essas 5.000 linhas | 11 s |

## O que o Ragnos faz por você

- **Só traz a página que se vê.** Quando a grade tem relações ou campos calculados, ele primeiro pede as chaves da página, já ordenadas, e depois completa essas poucas linhas. Assim, um total por subconsulta é calculado para 10 linhas e não para toda a tabela.
- **Conta uma vez, ou nenhuma.** Se a página traz menos linhas que o limite, o total já é conhecido e não é consultado.
- **Não busca letras em números.** Ao buscar "garcía", ele omite os campos calculados com regra `money`, `decimal`, `numeric` ou `integer`.
- **Resolve de uma vez os totais e as relações que você busca.** Em uma tabela de mais de 20.000 registros ele não soma os itens pedido por pedido: pede em uma única passagem quais pedidos somam o que você busca (veja [Campos calculados](#campos-calculados-que-sao-buscados-filtrados-ou-ordenados)).
- **Põe um teto no relatório avançado**, para que um relatório sem filtros não esgote a memória do servidor.

## O que cabe a você

### Índices

Acrescente um índice às colunas pelas quais se filtra com frequência e a todas as chaves estrangeiras:

```sql
CREATE INDEX orders_orderDate ON orders (orderDate);
```

A busca da grade procura o texto em qualquer parte do valor ("contém"), e um índice normal não serve para isso: o banco percorre a tabela. Com tabelas muito grandes, ensine os seus usuários a buscar em uma única coluna ou a usar o botão **Filtros**.

### Campos calculados que são buscados, filtrados ou ordenados

Um campo com `query` não pode ser indexado. Mostrá-lo na grade sai barato, mas **buscar, filtrar ou ordenar por ele obriga a calculá-lo em cada linha**. No teste, filtrar os pedidos com total maior que 10.000 levou 3 s no MariaDB e 4 s no PostgreSQL.

Esses tempos dependem de o Ragnos reconhecer a consulta e poder calcular todos os totais em uma única passagem. Ele faz isso quando ela tem esta forma:

```sql
select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`
```

- É um único `SUM`, `AVG`, `MIN` ou `MAX` sobre uma tabela, sem outras condições além da que une o item ao registro.
- A condição usa o campo ID do dataset, e ele é um número inteiro nas duas tabelas.
- O banco é MySQL, MariaDB, PostgreSQL, SQLite, Oracle ou SQL Server.
- A busca é de três caracteres ou mais e não há outra condição: nem outro filtro, nem `_filters()`, nem um mestre. Com outra condição restam menos linhas e convém ir uma por uma.

Com qualquer outra consulta (`COUNT`, `COALESCE(SUM(...), 0)`, várias tabelas) o resultado é igualmente correto, mas é calculado registro por registro: no teste, de duas a cinco vezes mais lento.

Se a pergunta é diária, guarde o valor em uma coluna com índice e atualize-o a partir do detalhe, nos hooks. No teste, as consultas do mesmo filtro caíram para 0,5 s:

```php
// No dataset de itens; orders.total é uma coluna real com índice
function _afterInsert() { $this->atualizarTotal(); }
function _afterUpdate() { $this->atualizarTotal(); }
function _afterDelete() { $this->atualizarTotal(); }

private function atualizarTotal(): void
{
    $this->db->table('orders')
        ->set('total', portableSql('(SELECT COALESCE(SUM(od.`quantityOrdered` * od.`priceEach`), 0)
                                     FROM orderdetails od
                                     WHERE od.`orderNumber` = orders.`orderNumber`)'), false)
        ->where('orderNumber', $this->master)
        ->update();
}
```

Os hooks rodam dentro da transação da gravação: o item e o total mudam juntos ou nenhum dos dois muda.

### Memória do banco de dados

O MariaDB e o MySQL reservam 128 MB para ter os dados à mão se não se diz outra coisa. Quando as tabelas não cabem ali, cada consulta grande volta a ler o disco: no teste, uma mesma consulta passou de 4 para mais de 20 s. Em um servidor dedicado ao banco, costuma-se dar a `innodb_buffer_pool_size` entre a metade e três quartos da memória:

```ini
[mysqld]
innodb_buffer_pool_size = 2G
```

### Teto do relatório avançado

O relatório é montado inteiro na memória e desenhado em uma única página. Se os filtros deixam mais de **20.000 linhas**, no lugar dele aparece um aviso com o número de linhas que pede para restringir os filtros. O teto é alterado por dataset:

```php
$this->setReportLimit(50000); // 0 = sem teto
```

Ao aumentá-lo, aumente também `memory_limit`. No teste, 114.000 linhas de quatro colunas couberam em 128 MB e levaram 7 s; um milhão não coube. O botão do Excel envia o relatório ao servidor, por isso `post_max_size` deve ser suficiente: calcule uns 4 MB para cada 20.000 linhas de quatro colunas.

### Importações grandes

O tempo cresce em proporção às linhas: entre 400 e 500 por segundo no teste, porque cada uma passa pelas validações, pelos hooks e pela auditoria. Se você aumentar o teto com `setImportLimit()`, revise `max_execution_time`, `upload_max_filesize` e o tempo limite do seu servidor web.

- Nos modos que buscam registros (atualizar, excluir), os **campos-chave devem ter índice**: sem ele, o banco percorre a tabela em cada linha.
- Para uma carga inicial de centenas de milhares de registros, use a ferramenta do seu banco de dados (`LOAD DATA`, `COPY`) ou um comando do `php spark`. É muito mais rápida, mas não executa validações, hooks nem auditoria.

## Muitas pessoas ao mesmo tempo

Medido com 100, e depois 200, pessoas simuladas que abrem listagens, buscam, mudam de página, editam clientes e pedem relatórios, cada uma com sua sessão e uma ação a cada 3 segundos (uma pessoa real costuma ir mais devagar). O banco tinha 100.000 clientes, 100.000 pedidos e 200.000 itens. Nginx, PHP-FPM com 20 processos e MariaDB dividiam uma máquina de 4 núcleos. Cada célula é o tempo normal (metade das requisições demora menos) e, entre parênteses, o que 95 % delas não ultrapassam.

| Operação | 50 pessoas | 100 pessoas | 200 pessoas |
|---|---|---|---|
| Página de uma listagem | 0,04 s (0,05) | 0,04 s (0,2) | 0,06 s (1,0) |
| Buscar em todas as colunas | 0,08 s (0,15) | 0,09 s (0,4) | 0,14 s (1,4) |
| Abrir uma ficha | 0,02 s (0,02) | 0,01 s (0,1) | 0,02 s (1,1) |
| Salvar | 0,02 s (0,02) | 0,02 s (0,06) | 0,02 s (0,8) |
| Relatório avançado de umas 2.800 linhas | 0,14 s (0,2) | 0,16 s (0,7) | 0,18 s (1,6) |

Com 200 pessoas nesse ritmo a máquina já está no seu limite: ela responde, mas às vezes é preciso esperar a vez.

O Firebird também atende bem a 100 pessoas, com quatro ajustes: veja [suas medidas e como fazê-los](firebird.md#13-muitas-pessoas-ao-mesmo-tempo).

### O que o Ragnos faz por você

- **Números sequenciais.** Se `_beforeInsert()` calcula "o próximo número" com `MAX + 1` e outra pessoa o pegou um instante antes, a chave única recusa a inclusão. O Ragnos desfaz a tentativa, chama o hook de novo e salva com o número novo. A coluna deve ser chave primária ou ter índice único: sem ele, ninguém detecta o repetido. Dentro de uma importação não há nova tentativa.
- **Itens de um mesmo mestre, um de cada vez.** Duas pessoas que adicionam itens ao mesmo pedido não recebem o mesmo número de item, e um hook que atualiza o total do pedido não provoca um bloqueio mútuo (*deadlock*). Os pedidos diferentes não esperam uns pelos outros. No MySQL, MariaDB, PostgreSQL e Firebird bloqueia-se a linha do mestre; no SQLite as gravações já vão uma de cada vez. No Oracle e no SQL Server não há esse bloqueio.
- **Um relatório lento não para o usuário.** O PHP atende uma de cada vez as requisições de uma mesma sessão. A grade, o relatório avançado, os dashboards e a exportação para o Excel liberam a sessão antes de consultar, por isso é possível continuar trabalhando em outra aba.
- **O cache é calculado uma vez.** Quando vence um resultado de `getCachedData()` ou de um widget com `cache`, uma requisição o calcula e as demais esperam por ela, em vez de todas repetirem a mesma consulta.
- **Um choque é explicado.** Se o banco cancela uma gravação porque outra pessoa escrevia o mesmo, o usuário lê que nada foi salvo e que deve tentar de novo.

### O que cabe a você

- **Use um servidor web de verdade.** `php spark serve` atende uma requisição por vez: é para desenvolver.
- **Ajuste `pm.max_children` do PHP-FPM.** É quantas requisições são atendidas ao mesmo tempo; as demais ficam na fila. Cada processo pode usar até `memory_limit`, e `max_connections` do banco deve ser maior que a soma dos processos.
- **Ponha `cache` nos widgets pesados de um dashboard** (`'cache' => 60`). No teste com 200 pessoas, o dashboard da demo caiu de 8 s para 0,2 s, e todo o resto acelerou porque o banco deixou de repetir as mesmas somas.
- **Nos seus próprios relatórios lentos, chame [`releaseSession()`](helpers.md#releasesession)** depois de `checkLogin()`.
- **Com vários servidores web**, guarde sessões e cache em um lugar comum, como o Redis: os arquivos de cada servidor não são compartilhados.
