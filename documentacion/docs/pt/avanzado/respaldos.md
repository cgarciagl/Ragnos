# Backups e recuperação

Um sistema feito com o Ragnos vive em dois lugares: o **banco de dados** e a **pasta do projeto**. Fazer backup só do banco deixa de fora os arquivos que seus usuários enviaram; fazer backup com o Git deixa de fora esses arquivos e também o `.env`.

![O que entra no backup e o que é criado de novo](img/respaldo_partes.jpg)

## O que precisa de backup

| O quê | Onde está | O Git guarda? |
| :--- | :--- | :--- |
| Dados, usuários, permissões, filtros salvos e log de auditoria | Banco de dados | Não |
| Senhas e configuração do servidor | `.env` | Não |
| Arquivos públicos enviados | `public/assets/uploads/`, `public/assets/img/usuarios/` (fotos dos usuários) e cada `uploadPath` que você declarar | Não |
| Arquivos [privados](../datasets/campos.md) (`'private' => true`) | `writable/uploads/` | Não |
| Seu código, `src/` e `composer.lock` | O resto do projeto | Sim |
| `vendor/`, `writable/cache/`, `writable/session/`, `writable/debugbar/` | | Não é preciso: são criados de novo |

O banco guarda só o **caminho** de cada arquivo. Se você restaura o banco sem os arquivos, as telas abrem bem, `ragnos:doctor` não aponta erros e os downloads dão 404.

!!! warning "Se você usa um `uploadPath` próprio, acrescente-o ao `.gitignore`"

    O `.gitignore` do Ragnos exclui `public/assets/uploads/` e `public/assets/img/usuarios/`. Com outra pasta (por exemplo, `'uploadPath' => 'assets/img/fotos'`), acrescente `public/assets/img/fotos/*`. Se não, os documentos dos seus usuários acabam no histórico do Git.

    Se você já os tinha guardado no Git, não use `git rm --cached` sem uma cópia: ao fazer `git pull` no servidor, o Git os apaga dali.

## Fazer o backup

Primeiro o banco e depois os arquivos. O Ragnos não apaga do disco os arquivos substituídos, por isso, nessa ordem, todo arquivo que o banco menciona está na cópia, mesmo que alguém envie um no meio do processo.

### 1. O banco de dados

**MySQL / MariaDB**

```bash
mysqldump --single-transaction --routines --triggers --no-tablespaces \
    --default-character-set=utf8mb4 -u ragnos -p ragnos > ragnos.sql
```

`--single-transaction` copia um momento exato sem parar o sistema. `utf8mb4` conserva os acentos e os emojis.

**PostgreSQL**

```bash
pg_dump -h localhost -U ragnos -Fc ragnos > ragnos.dump
```

**SQLite**

```bash
sqlite3 writable/ragnos.db "VACUUM INTO '/caminho/backups/ragnos.db'"
```

Não copie o `.db` diretamente com o sistema em uso: as últimas alterações podem ainda estar em `ragnos.db-wal`.

**Outros**

Use a ferramenta do seu banco: `expdp` no Oracle, `gbak` no Firebird e `BACKUP DATABASE` no SQL Server.

Com o [PyroStudio](../herramientas/pyrostudio.md) você também pode fazer isso sem terminal: *Backup / restauração* → *Fazer backup*.

### 2. Os arquivos

A partir da pasta do projeto:

```bash
tar -czf /caminho/backups/arquivos.tar.gz \
    --exclude=./vendor --exclude='./writable/cache/*' --exclude='./writable/session/*' \
    --exclude='./writable/debugbar/*' --exclude='./writable/logs/*' --exclude='./writable/*.db*' .
```

Inclui o `.env`, o código e todas as pastas de arquivos enviados. Em uma hospedagem sem terminal, compacte a pasta do projeto com o gerenciador de arquivos (ative *mostrar arquivos ocultos* para que o `.env` entre).

### Fazer todos os dias

Salve este script fora da pasta pública e agende-o com o `cron`:

```bash
#!/bin/sh
# backup.sh: banco de dados + arquivos, conserva 30 dias
set -eu
umask 077                               # só o dono pode ler os backups
PROJETO=/var/www/ragnos
DESTINO=/var/backups/ragnos
BANCO=ragnos
HOJE=$(date +%Y-%m-%d-%H%M)

mkdir -p "$DESTINO"
# /root/ragnos.cnf contém: [client], user=... e password=...
mysqldump --defaults-extra-file=/root/ragnos.cnf --single-transaction --routines --triggers \
    --no-tablespaces --default-character-set=utf8mb4 "$BANCO" > "$DESTINO/banco-$HOJE.sql"
gzip "$DESTINO/banco-$HOJE.sql"
tar -czf "$DESTINO/arquivos-$HOJE.tar.gz" -C "$PROJETO" \
    --exclude=./vendor --exclude='./writable/cache/*' --exclude='./writable/session/*' \
    --exclude='./writable/debugbar/*' --exclude='./writable/logs/*' --exclude='./writable/*.db*' .
find "$DESTINO" -name '*.gz' -mtime +30 -delete
```

```cron
30 2 * * * /root/backup.sh
```

Copie os backups para **outro servidor ou serviço**: se o disco se perde, perdem-se também os que estiverem nele. Trate-os como dados confidenciais, porque levam o `.env` e todas as informações dos seus usuários. Nunca os deixe dentro de `public/`.

## Restaurar

Estes passos servem para um servidor novo e para substituir uma instalação danificada. No segundo caso, feche primeiro o acesso ao site e **renomeie a pasta anterior** em vez de descompactar por cima.

1. **Os arquivos**, em uma pasta vazia:

    ```bash
    mkdir /var/www/ragnos
    tar -xzf arquivos.tar.gz -C /var/www/ragnos
    cd /var/www/ragnos
    composer install --no-dev
    ```

2. **O banco, sempre em um banco vazio.** Se ele já existe, exclua-o e crie-o de novo (antes, faça uma cópia se ele tem algo que você queira conservar). Um backup carregado por cima só substitui suas próprias tabelas; as que foram criadas depois permanecem, inclusive `migrations`, e o banco fica misturado.

    **MySQL / MariaDB**

    ```bash
    mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    mysql -u ragnos -p ragnos < ragnos.sql
    ```

    Se você adicionou views, *triggers* ou funções e o usuário é outro, a carga para **no meio** com `ERROR 1227 ... SUPER`. Crie de novo o banco vazio e carregue o backup sem o dono original:

    ```bash
    sed -E 's/DEFINER=`[^`]+`@`[^`]+`//g' ragnos.sql | mysql -u ragnos -p ragnos
    ```

    **PostgreSQL**

    ```bash
    createdb -h localhost -U postgres -O ragnos ragnos
    pg_restore -h localhost -U ragnos --no-owner --no-privileges -d ragnos ragnos.dump
    ```

    **SQLite**

    ```bash
    rm -f writable/ragnos.db writable/ragnos.db-wal writable/ragnos.db-shm
    cp /caminho/backups/ragnos.db writable/ragnos.db
    ```

    Apague sempre o `-wal` e o `-shm` anteriores: o SQLite os aplicaria sobre o banco restaurado e o danificaria.

3. **O `.env`**: se mudou o servidor, o domínio ou a senha do banco, ajuste `app.baseURL` e `database.default.*`.
4. **Permissões**: o servidor web deve poder escrever em `writable/` e nas pastas de arquivos enviados.

    ```bash
    chown -R www-data:www-data writable public/assets/uploads public/assets/img/usuarios
    ```

5. **Reinicie o PHP** (`php-fpm` ou Apache) para que ele não continue usando código anterior na memória.
6. **Confira**: `php spark ragnos:doctor`, faça login e abra um registro com um arquivo público e outro com um arquivo privado.

Os usuários entram com a mesma senha e o mesmo app autenticador, e os tokens da API que estavam vigentes no momento do backup continuam servindo. Quem trocou a senha **depois** do backup volta à anterior.

!!! tip "Ensaie antes de precisar"

    Restaure um backup real em outra pasta e outro banco, com outro `app.baseURL`. É a única forma de saber se ele serve e quanto tempo leva.

## Voltar atrás em uma atualização do Ragnos

O procedimento está em [Atualizar o Ragnos](../fundamentos/actualizacion.md#voltar-a-versao-anterior).
