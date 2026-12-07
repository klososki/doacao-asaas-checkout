# Como rodar em HTTPS

O `iniciar.bat` usa o `php artisan serve`, que só funciona em HTTP. Para HTTPS, use o Apache do XAMPP.

1. Abra `docs/https/loja-ssl.conf` e troque `SEU_USUARIO` pelo seu usuário do Windows (nas duas linhas com o caminho da pasta `public`).
2. Copie o conteúdo do arquivo para o final de `C:\xampp\apache\conf\extra\httpd-vhosts.conf`.
3. No painel do XAMPP, clique em Stop e depois em Start no Apache.
4. No `.env` do projeto, altere:
   ```
   APP_URL=https://loja.localhost
   SESSION_SECURE_COOKIE=true
   ```
5. Rode `php artisan config:clear`.
6. Acesse <https://loja.localhost>.

Na primeira vez o navegador mostra um aviso, porque o certificado do XAMPP não é de uma autoridade reconhecida. Clique em "Avançado" e continue.

## Webhook do Asaas

O Asaas só envia webhooks para um endereço público em HTTPS. Para isso, use um túnel:

1. Com a loja rodando, execute `ngrok http 8000`.
2. No `.env`:
   ```
   APP_URL=https://SEU-ENDERECO.ngrok-free.app
   TRUSTED_PROXIES=*
   SESSION_SECURE_COOKIE=true
   ```
3. Rode `php artisan config:clear`.
4. No painel do Asaas, cadastre `https://SEU-ENDERECO.ngrok-free.app/api/webhooks/asaas` com o mesmo valor de `PAYMENT_WEBHOOK_TOKEN`.
