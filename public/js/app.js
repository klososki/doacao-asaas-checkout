document.addEventListener('DOMContentLoaded', () => {
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const brl = (c) => (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    const el = (tag, cls, text) => {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    };

    $$('form.checkout-form').forEach((form) => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = 'Processando...';
            }
        });
    });

    $$('form.add-carrinho').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            if (e.submitter?.hasAttribute('data-comprar-agora')) return;
            e.preventDefault();
            const button = e.submitter;
            const texto = button.textContent;
            button.disabled = true;
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new FormData(form),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message);
                const badge = $('#qtd-carrinho');
                badge.textContent = data.itens_no_carrinho;
                badge.hidden = false;
                button.textContent = 'Adicionado!';
            } catch (err) {
                button.textContent = 'Erro, tente de novo';
            }
            setTimeout(() => { button.textContent = texto; button.disabled = false; }, 1500);
        });
    });

    const busca = $('form.busca');
    if (busca) {
        const input = $('input', busca);
        const lista = $('.busca-resultados', busca);
        let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const termo = input.value.trim();
            if (termo.length < 2) { lista.hidden = true; return; }
            timer = setTimeout(async () => {
                const res = await fetch(`${busca.dataset.url}?busca=${encodeURIComponent(termo)}`, { headers: { Accept: 'application/json' } });
                const produtos = await res.json();
                lista.replaceChildren();
                if (!produtos.length) lista.append(el('div', 'list-group-item small text-secondary', 'Nenhum produto encontrado'));
                produtos.slice(0, 6).forEach((p) => {
                    const a = el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2');
                    a.href = `${busca.action}?q=${encodeURIComponent(p.nome)}`;
                    const img = el('img');
                    img.src = p.imagem_url;
                    img.alt = '';
                    a.append(img, el('span', 'flex-grow-1', p.nome), el('small', 'text-secondary', brl(p.preco_centavos)));
                    lista.append(a);
                });
                lista.hidden = false;
            }, 250);
        });
        document.addEventListener('click', (e) => { if (!busca.contains(e.target)) lista.hidden = true; });
    }

    const cpf = $('#cpf');
    cpf?.addEventListener('input', () => {
        const d = cpf.value.replace(/\D/g, '').slice(0, 11);
        cpf.value = d
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    });

    $$('[data-valor]').forEach((b) => b.addEventListener('click', () => { $('#amount').value = b.dataset.valor; }));

    const copy = $('#copy-pix');
    copy?.addEventListener('click', async () => {
        const code = $('#pix-code');
        try {
            await navigator.clipboard.writeText(code.value);
            copy.textContent = 'Copiado';
        } catch {
            code.select();
        }
    });

    const box = $('#order-status');
    if (box?.dataset.statusUrl) {
        const warning = $('#status-warning');
        const timer = setInterval(async () => {
            try {
                const res = await fetch(box.dataset.statusUrl, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                warning.textContent = data.aviso || '';
                warning.hidden = !data.aviso;
                if (data.status !== box.dataset.status) {
                    clearInterval(timer);
                    location.reload();
                }
            } catch {
                warning.textContent = 'Sem conexão. Tentando novamente...';
                warning.hidden = false;
            }
        }, 4000);
    }

    const cenarios = $$('.cenario');
    if (cenarios.length) {
        const resumo = $('#resumo');
        const atualizarResumo = () => {
            const conta = (s) => cenarios.filter((c) => c.dataset.estado === s).length;
            const feitos = conta('ok') + conta('falha') + conta('pulado');
            resumo.textContent = `${feitos} de ${cenarios.length} executados, ${conta('ok')} ok, ${conta('falha')} com falha, ${conta('pulado')} pulados`;
        };

        const rodar = async (c) => {
            const estado = $('.estado', c);
            const passos = $('.passos', c);
            c.dataset.estado = 'rodando';
            estado.textContent = 'rodando...';
            passos.replaceChildren();
            try {
                const res = await fetch(c.dataset.url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ manter: $('#manter-dados').checked }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);
                passos.hidden = false;
                for (const p of data.passos) {
                    const li = el('li', p.ok ? '' : 'falha', p.texto);
                    if (p.ms) li.append(el('span', 'ms', `(${p.ms} ms)`));
                    passos.append(li);
                    await new Promise((r) => setTimeout(r, 60));
                }
                c.dataset.estado = data.pulado ? 'pulado' : (data.ok ? 'ok' : 'falha');
                estado.textContent = data.pulado ? 'pulado' : `${data.ok ? 'ok' : 'falhou'} (${data.ms} ms)`;
            } catch (err) {
                c.dataset.estado = 'falha';
                estado.textContent = 'erro';
                passos.hidden = false;
                passos.append(el('li', 'falha', err.message));
            }
            atualizarResumo();
        };

        cenarios.forEach((c) => $('.rodar', c).addEventListener('click', () => rodar(c)));
        $('#rodar-todos').addEventListener('click', async (e) => {
            e.target.disabled = true;
            for (const c of cenarios) await rodar(c);
            e.target.disabled = false;
        });
    }

    const painel = $('#painel-logs');
    if (painel) {
        let dados = null;
        const hora = (iso) => {
            if (!iso) return '';
            const d = new Date(iso.replace(' ', 'T') + 'Z');
            return isNaN(d) ? iso : d.toLocaleTimeString('pt-BR');
        };
        const linha = (...cols) => {
            const tr = el('tr');
            cols.forEach((c) => {
                const td = el('td');
                if (c instanceof Node) td.append(c); else td.textContent = c ?? '';
                tr.append(td);
            });
            return tr;
        };
        const vazio = (texto) => [linha(texto)];

        const desenhar = () => {
            $('#ambiente').replaceChildren(...Object.entries(dados.ambiente).map(([k, v]) => linha(k, v)));
            $('#contagem').textContent = Object.entries(dados.contagem).map(([s, n]) => `${s}: ${n}`).join(', ');

            $('#pedidos').replaceChildren(...(dados.pedidos.length ? dados.pedidos.map((p) => {
                const a = el('a', '', p.id.slice(0, 8));
                a.href = p.url;
                a.target = '_blank';
                return linha(a, p.tipo, p.total, el('span', `badge text-bg-${p.badge}`, p.status), `${p.provedor || '-'}${p.status_provedor ? ` (${p.status_provedor})` : ''}`, p.criado);
            }) : vazio('Nenhum pedido.')));

            $('#webhooks').replaceChildren(...(dados.webhooks.length ? dados.webhooks.map((w) =>
                linha(hora(w.received_at), w.type, w.external_reference || '-', w.result || '-')) : vazio('Nenhum webhook.')));

            $('#historico').replaceChildren(...(dados.historico.length ? dados.historico.map((h) =>
                linha(hora(h.created_at), h.public_id.slice(0, 8), `${h.from_status || 'novo'} para ${h.to_status}`, h.source)) : vazio('Sem mudanças.')));

            const nivel = $('#nivel').value;
            const logs = dados.logs.filter((l) => !nivel || l.nivel === nivel || (nivel === 'error' && l.nivel === 'critical'));
            $('#linhas').replaceChildren(...(logs.length ? logs.map((l) => {
                const div = el('div');
                div.append(`${l.em} `, el('span', l.nivel, l.nivel.toUpperCase()), ` ${l.mensagem} ${l.contexto}`);
                return div;
            }) : [el('div', '', 'Nada no log.')]));
            $('#atualizado').textContent = `atualizado às ${new Date().toLocaleTimeString('pt-BR')}`;
        };

        const carregar = async () => {
            try {
                const res = await fetch(painel.dataset.url, { headers: { Accept: 'application/json' } });
                dados = await res.json();
                desenhar();
            } catch {
                $('#atualizado').textContent = 'sem conexão';
            }
        };
        $('#nivel').addEventListener('change', () => dados && desenhar());
        carregar();
        setInterval(() => { if ($('#auto').checked && !document.hidden) carregar(); }, 3000);
    }
});
