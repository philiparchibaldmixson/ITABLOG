# ITABLOG

Blog profissional com painel administrativo e múltiplos papéis, em HTML, CSS, JavaScript e PHP.
Feito para hospedagem compartilhada (HostGator/cPanel) e **sem `.htaccess`**: todas as rotas usam
query string (`index.php?p=post&slug=meu-post`) e a proteção dos arquivos é feita em PHP.

## Requisitos

- PHP 7.4 ou superior (recomendado 8.1+), com `pdo_mysql`, `mbstring`, `gd`, `fileinfo` e `json` (e `openssl` para enviar e-mail por SMTP)
- MySQL 5.7+ ou MariaDB 10.2+
- Permissão de escrita em `app/`, `app/cache/`, `app/logs/` e `uploads/`

Não usa Composer, Node, cron nem SSH.

## Instalação na HostGator

1. **Envie os arquivos.** No cPanel, abra o *Gerenciador de Arquivos* (ou use FTP) e envie o
   conteúdo desta pasta para `public_html/` (ou para uma subpasta, como `public_html/blog/`).
   O `index.php` deve ficar na raiz da pasta escolhida. Não há `index.html` na raiz.
2. **Crie o banco.** Em *cPanel → MySQL® Databases*: crie um banco, crie um usuário e
   adicione o usuário ao banco com **todos os privilégios**. Anote os três dados.
3. **Confira o PHP.** Em *cPanel → MultiPHP Manager*, selecione PHP 8.1 ou superior para o domínio.
4. **Rode o instalador.** Acesse `https://seudominio.com.br/install.php`, informe os dados do
   banco (host: `localhost`) e crie a conta de administrador. Mantenha a URL base detectada.
5. **Apague o `install.php`.** Ele se bloqueia sozinho ao terminar, mas não deve ficar no
   servidor. O painel mostra um botão para apagá-lo. Se preferir, apague também este `LEIAME.md`.
6. **Ative o HTTPS** (*cPanel → SSL/TLS Status*) e, acessando o painel por `https://`, ligue
   *Configurações → Avançado → Exigir HTTPS*. Se a instalação já foi feita por HTTPS, a opção vem ligada.

Se o instalador acusar falta de permissão, ajuste as pastas indicadas para `755`.

Para mover o site de pasta ou de domínio, basta mover os arquivos: os endereços internos são
calculados em tempo de execução.

## Acesso

| Onde | Endereço |
|---|---|
| Site | `/` |
| Painel | `/admin/` |
| Conta do leitor | `/index.php?p=entrar` |
| RSS | `/feed.php` |
| Sitemap | `/sitemap.php` (envie este endereço ao Google Search Console) |

O instalador grava um `robots.txt` estático quando o blog fica na raiz do domínio.
Em subpasta, use `robots.php` como referência para o `robots.txt` do domínio.

### Contas de demonstração

Criadas apenas se você marcar "Incluir conteúdo de demonstração". A senha é **gerada na hora e
exibida uma única vez** na tela final do instalador (não existe senha padrão).

| Papel | E-mail |
|---|---|
| Editor | `editor@example.com` |
| Autor | `autor@example.com` |
| Colaborador | `colaborador@example.com` |
| Leitor | `leitor@example.com` |

Troque as senhas ou exclua essas contas em *Usuários* antes de divulgar o site.

## Papéis e permissões

| Papel | Pode |
|---|---|
| **Administrador** | Tudo: usuários e papéis, configurações, menus, páginas, mensagens, assinantes, auditoria, backup e todo o conteúdo |
| **Editor** | Criar, editar, publicar e excluir qualquer post; categorias e tags; mídia; moderar comentários |
| **Autor** | Criar, editar e publicar os próprios posts; enviar imagens |
| **Colaborador** | Escrever rascunhos e enviar para revisão; não publica nem envia imagens |
| **Leitor** | Conta pública: comentar, favoritar posts e editar o próprio perfil; não acessa o painel |

A matriz fica em `role_caps()` e toda verificação passa por `can($usuario, 'acao')`, em
`app/core/auth.php`. Regras fixas: ninguém altera o próprio papel; o último administrador ativo
não pode ser rebaixado, bloqueado nem excluído; as permissões são conferidas no servidor em cada
requisição. Em *Configurações* dá para exigir revisão também dos autores.

## Segurança sem `.htaccess`

- [x] Nenhum `.htaccess`, `web.config`, `php.ini` ou `.user.ini`
- [x] Todo arquivo de `app/` começa com uma guarda e responde 403 se aberto pelo navegador
- [x] `app/config.php` é PHP puro (as credenciais nunca saem como texto); cache e logs também são `.php` com guarda
- [x] `index.html` vazio em cada subpasta, para não listar arquivos
- [x] Instalador se bloqueia após o uso
- [x] Senhas com `password_hash`; sessão `HttpOnly`, `SameSite=Lax` e `Secure` em HTTPS, regenerada no login
- [x] Token CSRF em todos os formulários e ações POST
- [x] Consultas 100% preparadas (PDO)
- [x] Saída escapada por padrão; conteúdo dos posts passa por lista de permissões de tags e atributos
- [x] Upload: só JPG, PNG, WebP e GIF, tipo conferido pelo conteúdo, imagem redesenhada com GD, nome aleatório
- [x] Limite de tentativas em login, comentário, contato, newsletter, cadastro e recuperação de senha
- [x] Opção "Exigir HTTPS" (*Configurações → Avançado*): redireciona `http://` para `https://` pelo PHP; nasce ligada quando a instalação é feita por HTTPS
- [x] Cabeçalhos enviados pelo PHP: CSP com nonce, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`
- [x] Erros detalhados só em `app/logs/`; o visitante vê mensagens genéricas
- [x] Registro de auditoria das ações sensíveis

Cuidados que dependem de você: manter o HTTPS ativo, apagar o `install.php`, usar senhas fortes e
fazer backup (*Painel → Backup* gera o `.sql`; a pasta `uploads/` deve ser copiada à parte).

## Estrutura

```
index.php      site público e roteador
install.php    instalador (apague após usar)
asset.php      entrega CSS, JS e fontes minificados, com gzip e cache longo
feed.php  sitemap.php  robots.php
admin/         painel
app/           núcleo: configuração, banco, permissões, páginas, cache e logs
assets/        CSS, JS, fontes, imagens e arquivos da marca
uploads/       imagens enviadas
```

CSS e JS ficam em `assets/css` e `assets/js`, sem etapa de build: o `asset.php` junta, minifica e
versiona os arquivos sozinho quando eles mudam.

## Identidade visual

O guia completo (logo, cores, tipografia e componentes) está em *Painel → Guia da marca*.
Os arquivos do logo ficam em `assets/brand/`. As fontes Inter e Fraunces estão em `assets/fonts/`,
sob a licença SIL Open Font License (textos incluídos na mesma pasta).

## Solução de problemas

- **Página em branco ou erro 500:** veja o arquivo mais recente em `app/logs/` pelo Gerenciador de
  Arquivos. Para ver o detalhe na tela, mude temporariamente `'debug' => true` em `app/config.php`.
- **E-mails não chegam (recuperação de senha, avisos de contato):** configure o envio por SMTP em
  *Configurações → E-mail*, com uma caixa de e-mail do próprio domínio, e use o botão
  **Salvar e enviar teste**, que mostra a resposta do servidor. Sem SMTP o site usa `mail()`, que sai
  do servidor web: se o SPF do domínio não autoriza esse servidor (caso comum quando o e-mail é da
  Titan, do Google ou da Microsoft), os destinatários descartam a mensagem em silêncio.
  Titan/HostGator: servidor `smtp.titan.email`, SSL na porta 465 (ou STARTTLS na 587), usuário = o
  endereço completo da caixa. Deixe "Remetente" em branco.
- **O teste de SMTP falha com "535 authentication failed" e a senha está certa:** na Titan, a caixa
  só aceita login de fora do webmail depois de liberado o acesso externo. Entre no webmail da Titan,
  abra *Configurações* (engrenagem) e clique em **Ative o Titan nos outros aplicativos**. Verificação
  em duas etapas na caixa também pode barrar o login por SMTP.
- **Site inacessível depois de ligar "Exigir HTTPS"** (por exemplo, se o certificado SSL venceu): acrescente
  `'force_https' => false,` em `app/config.php`. Esse valor tem prioridade sobre o painel.
- **Perdeu a senha e o e-mail ainda não funciona:** mude `'debug' => false` para `true` em
  `app/config.php`, peça a recuperação de novo e copie o link que aparece no arquivo mais recente de
  `app/logs/` (pelo Gerenciador de Arquivos). Depois volte o `debug` para `false`.
- **Upload recusado por tamanho:** o limite do painel não ultrapassa o `upload_max_filesize` do
  servidor (ajustável em *cPanel → MultiPHP INI Editor*).
