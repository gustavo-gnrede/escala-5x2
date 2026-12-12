# Portal de Escalas

Portal web em PHP para cadastrar colaboradores, definir regras e gerar escalas automaticamente. Inclui painel do RH, folgas manuais, férias, feriados, PDF e consulta individual por CPF. A instalação começa vazia, sem funcionários ou marca de uma empresa.

**Teste online:** [abrir a escala fictícia](https://gnrede.com.br/escala/?demo=1) · CPF de demonstração: **000.000.000-00**.

## Instalação com Docker

Requisitos: Docker com Compose. Na pasta do projeto:

```bash
docker compose up -d --build
docker compose exec --user www-data web php /var/www/app/cli.php usuario admin
```

O segundo comando pede a senha no terminal. Abra `http://localhost:8080/admin/`, entre com `admin` e configure marca, regras, feriados e colaboradores. O portal dos colaboradores fica em `http://localhost:8080/`. Para usar outra porta, crie um arquivo `.env` com `PORTA=8081` antes de iniciar.

Os dados ficam no volume Docker `escala_dados` e sobrevivem à recriação do contêiner. Guarde uma cópia do volume antes de atualizar. Não execute `docker compose down -v` se quiser preservar os dados.

## Instalação sem Docker

Requisitos: PHP 8.2 ou superior, extensões `mbstring` e `gd`, servidor Apache com `.htaccess` habilitado. Configure a raiz pública do site como a pasta `public/`; a pasta `app/` deve ficar fora da raiz pública e ter `app/dados/` gravável pelo usuário do PHP. Execute como esse usuário:

```bash
php app/cli.php usuario admin
```

Também é possível definir `ESCALA_APP` com o caminho absoluto de `app/` se ela não estiver ao lado de `public/`. Para experimentar localmente, use `php -S localhost:8080 -t public` depois de criar o administrador; o servidor embutido é apenas para desenvolvimento.

## Uso

1. No painel administrativo, ajuste **Marca** e **Regras do gerador** para a empresa.
2. Cadastre feriados locais e colaboradores. A escala é gerada ao cadastrar ou alterar dados.
3. Confira **Verificação das regras** e ajuste conflitos antes de distribuir a escala.
4. Entregue a URL do portal aos colaboradores. Cada pessoa consulta sua própria escala usando o CPF cadastrado.

O gerador ajuda a montar a escala, mas o RH deve conferir regras trabalhistas, acordos coletivos, cobertura de turnos e feriados aplicáveis. A instalação não traz feriados pré-cadastrados.

## Demonstração

Teste a [escala fictícia de Ana Exemplo](https://gnrede.com.br/escala/?demo=1) usando o botão **Abrir demonstração** ou o CPF de teste **000.000.000-00**. O calendário vai de **16/12/2026 a 31/12/2027**, com férias de 05/07 a 03/08/2027 e duas folgas por semana. São 5 dias de trabalho de 8h24 (42 horas semanais) até a semana anterior à transição; na semana de 13/12/2027 a jornada passa a 8 horas por dia (40 horas semanais), pois o novo teto entra em vigor em 16/12/2027. A jornada diária de 8h24 em uma aplicação real depende de acordo ou convenção coletiva, conforme a [Emenda Constitucional 141/2026](https://planalto.gov.br/ccivil_03/constituicao/emendas/emc/emc141.htm). O CPF é deliberadamente inválido e só funciona com a demonstração ativada.

No link de demonstração, uma fonte privada fornece a sequência de trabalho e folgas de referência. A resposta pública troca o nome e não inclui o CPF da fonte. As férias fictícias são aplicadas apenas à cópia em memória; os dados originais não são alterados. A instalação clonada usa o calendário fictício incluído no código e não depende dessa fonte privada.

Em uma instalação clonada, a demonstração vem desativada. Para ativá-la com Docker, adicione `ESCALA_DEMO=1` ao arquivo `.env` e execute `docker compose up -d`. Sem Docker, crie o arquivo vazio `app/demo.enabled` fora da raiz pública. Remova essa configuração para ocultar a demonstração.

## Atualizar

O painel administrativo mostra a versão instalada em **Conta → Atualizações**. Ao entrar, ele consulta o arquivo público `VERSION` deste repositório e avisa quando há uma versão mais recente. O botão **Verificar agora** repete a consulta. O painel não instala código automaticamente; a atualização é feita no servidor.

Antes de atualizar, faça backup dos dados. Em uma instalação Docker, na pasta clonada:

```bash
git pull --ff-only
docker compose up -d --build
```

O volume `escala_dados` permanece intacto. Em uma instalação sem Docker, atualize os arquivos `public/`, `app/` e `VERSION`, preservando `app/dados/` e suas permissões. Mantenha `app/` fora da raiz pública. A verificação de versão requer acesso de saída por HTTPS a `raw.githubusercontent.com`; se a consulta falhar, o painel apenas mostrará que não conseguiu verificar.

Ao publicar uma nova versão do projeto, aumente o número no arquivo `VERSION` no formato `MAJOR.MINOR.PATCH`.

## Privacidade e segurança

O acesso do colaborador usa somente o CPF. Quem souber o CPF cadastrado poderá consultar a escala dessa pessoa; avalie se esse nível de acesso atende à política da sua empresa antes de expor o portal à internet. O painel administrativo usa usuário e senha, sessões e limitação de tentativas. Em produção, use HTTPS.

Nunca coloque `app/dados/` na raiz pública, nem envie essa pasta, backups, logs, senhas ou dados de funcionários ao Git. O `.gitignore` exclui os dados da instalação.

## Administração

```bash
docker compose exec --user www-data web php /var/www/app/cli.php listar
docker compose exec --user www-data web php /var/www/app/cli.php usuario outro_admin
docker compose exec --user www-data web php /var/www/app/cli.php remover outro_admin
```

O projeto usa PHP e JavaScript sem dependências de aplicação. Os dados são arquivos JSON privados; não há banco de dados externo.

## Licença

MIT. Consulte [LICENSE](LICENSE).
