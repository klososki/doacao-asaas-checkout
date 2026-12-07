<div class="mb-3"><label class="form-label" for="buyer_name">Nome</label><input class="form-control" id="buyer_name" name="buyer_name" value="{{ old('buyer_name') }}" maxlength="120" autocomplete="name" required></div>
<div class="mb-3"><label class="form-label" for="buyer_email">E-mail</label><input class="form-control" id="buyer_email" type="email" name="buyer_email" value="{{ old('buyer_email') }}" maxlength="160" autocomplete="email" required></div>
<div class="mb-3">
    <label class="form-label" for="cpf">CPF</label>
    <input class="form-control" id="cpf" name="cpf" inputmode="numeric" maxlength="14" placeholder="000.000.000-00" autocomplete="off" required>
    <div class="form-text">CPF de teste: 529.982.247-25 (não fica salvo no banco).</div>
</div>
<fieldset class="mb-3">
    <legend class="form-label fs-6">Forma de pagamento</legend>
    <div class="form-check"><input class="form-check-input" type="radio" name="method" id="method-pix" value="pix" @checked(old('method', 'pix') === 'pix')><label class="form-check-label" for="method-pix">Pix</label></div>
    <div class="form-check"><input class="form-check-input" type="radio" name="method" id="method-card" value="card" @checked(old('method') === 'card')><label class="form-check-label" for="method-card">Cartão de crédito</label></div>
</fieldset>
