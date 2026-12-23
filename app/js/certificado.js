// =====================================================================
//  CERTIFICADO DE GARANTIA EM PDF (usado pelo app e pela página /garantia)
//  Precisa do pdf-lib (js/pdf-lib.min.js) carregado antes.
//  montarCertificado(dados, endereçoDaLogo) -> Promise com os bytes do PDF
// =====================================================================
(function () {
  // Monta o PDF (A4) com a logomarca, os dados da loja, do cliente, do pedido e da garantia.
  window.montarCertificado = function (d, urlLogo) {
    var L = window.PDFLib, rgb = L.rgb;
    var VERM = rgb(0.678, 0.094, 0.094), ESCURO = rgb(0.12, 0.16, 0.23), SUAVE = rgb(0.39, 0.45, 0.55), LINHA = rgb(0.88, 0.9, 0.93);
    var EXTRAS = '€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ';
    var limpo = function (t) {   // só caracteres que a fonte do PDF conhece
      return String(t == null ? '' : t).replace(/[\u2010-\u2012]/g, '-').split('').map(function (c) {
        var n = c.charCodeAt(0);
        return (n >= 32 && n < 127) || (n >= 160 && n < 256) || EXTRAS.indexOf(c) >= 0 ? c : (n < 32 ? ' ' : '?');
      }).join('');
    };
    return Promise.all([
      L.PDFDocument.create(),
      fetch(urlLogo || 'icones/logo-certificado.png').then(function (r) { if (!r.ok) throw new Error('logo'); return r.arrayBuffer(); }),
    ]).then(function (res) {
      var pdf = res[0];
      pdf.setTitle('Certificado de Garantia - Pedido ' + d.numero);
      pdf.setAuthor(limpo(d.otica.nome)); pdf.setCreator(limpo(d.otica.nome));
      return Promise.all([pdf, pdf.embedFont(L.StandardFonts.Helvetica), pdf.embedFont(L.StandardFonts.HelveticaBold), pdf.embedPng(res[1])]);
    }).then(function (r) {
      var pdf = r[0], fonte = r[1], negrito = r[2], logo = r[3];
      var W = 595.28, H = 841.89, M = 48, LARG = W - 2 * M;
      var pagina = pdf.addPage([W, H]), y = H - M;

      var texto = function (t, x, yy, tam, f, cor) { pagina.drawText(limpo(t), { x: x, y: yy, size: tam, font: f || fonte, color: cor || ESCURO }); };
      var quebrar = function (t, f, tam, largura) {
        var palavras = limpo(t).split(/\s+/), linhas = [], atual = '';
        palavras.forEach(function (p) {
          var teste = atual ? atual + ' ' + p : p;
          if (f.widthOfTextAtSize(teste, tam) > largura && atual) { linhas.push(atual); atual = p; } else atual = teste;
        });
        if (atual) linhas.push(atual);
        return linhas.length ? linhas : [''];
      };
      var novaPaginaSePreciso = function (altura) {
        if (y - altura < M + 40) { pagina = pdf.addPage([W, H]); y = H - M; }
      };
      var secao = function (titulo) {
        novaPaginaSePreciso(40);
        y -= 22;
        texto(titulo.toUpperCase(), M, y, 10, negrito, VERM);
        y -= 7;
        pagina.drawLine({ start: { x: M, y: y }, end: { x: W - M, y: y }, thickness: 0.8, color: LINHA });
        y -= 4;
      };
      var campo = function (rotulo, valor) {
        if (!valor) return;
        var linhas = quebrar(valor, fonte, 10.5, LARG - 150);
        novaPaginaSePreciso(14 * linhas.length + 4);
        y -= 15;
        texto(rotulo, M, y, 9.5, fonte, SUAVE);
        linhas.forEach(function (l, i) { texto(l, M + 150, y - i * 13.5, 10.5, fonte, ESCURO); });
        y -= (linhas.length - 1) * 13.5;
      };

      // ----- cabeçalho: logomarca + título
      var lh = 78, lw = logo.width * lh / logo.height;
      pagina.drawImage(logo, { x: M, y: y - lh, width: lw, height: lh });
      var tit = 'CERTIFICADO DE GARANTIA';
      texto(tit, W - M - negrito.widthOfTextAtSize(tit, 17), y - 30, 17, negrito, ESCURO);
      var sub = 'Pedido nº ' + d.numero;
      texto(sub, W - M - fonte.widthOfTextAtSize(limpo(sub), 12), y - 50, 12, fonte, VERM);
      var emi = 'Emitido em ' + d.emitido;
      texto(emi, W - M - fonte.widthOfTextAtSize(limpo(emi), 9), y - 66, 9, fonte, SUAVE);
      y -= lh + 6;

      // ----- ótica
      secao('Ótica');
      campo('Empresa', d.otica.nome + (d.otica.loja ? ' - Loja ' + d.otica.loja : ''));
      campo('CNPJ', d.otica.cnpj);
      campo('Endereço', d.otica.endereco);
      campo('Cidade', d.otica.cidade);
      campo('Telefone', d.otica.telefone);
      campo('WhatsApp', d.otica.whatsapp);
      campo('E-mail', d.otica.email);

      // ----- cliente
      secao('Cliente');
      campo('Nome', d.cliente.nome);
      campo('Telefone', d.cliente.telefone);

      // ----- pedido
      secao('Pedido');
      campo('Número do pedido', d.numero);
      campo('Data da compra', d.datas.compra);
      campo('Data da entrega', d.datas.entrega);
      campo('Previsão de entrega', d.datas.previsao);
      campo('Valor total', d.valor);

      // ----- características
      secao('Características');
      campo('Tipo de lente', d.lentes.tipo);
      campo('Material', d.lentes.material);
      campo('Tratamento', d.lentes.tratamento);
      campo('Observação', d.lentes.obs);
      campo('Armação', d.armacao);

      // ----- garantia (tabela)
      secao('Garantia');
      var cols = [M, M + 120, M + 255, M + 350, M + 430];
      novaPaginaSePreciso(20 + 18 * d.garantias.length);
      y -= 15;
      ['Item', 'Tipo', 'Prazo', 'Válida até', 'Situação'].forEach(function (c, i) { texto(c, cols[i], y, 9, negrito, SUAVE); });
      d.garantias.forEach(function (g) {
        y -= 17;
        texto(g.item, cols[0], y, 10.5, negrito, ESCURO);
        texto(g.detalhe || '-', cols[1], y, 10, fonte, ESCURO);
        texto(g.prazo, cols[2], y, 10, fonte, ESCURO);
        texto(g.ate, cols[3], y, 10, fonte, ESCURO);
        texto(g.situacao, cols[4], y, 10, negrito, g.situacao === 'Na garantia' ? rgb(0.09, 0.5, 0.24) : SUAVE);
      });
      y -= 6;
      campo('Início da garantia', 'Prazos contados a partir da data da compra (' + d.datas.compra + ').');

      // ----- condições
      if (d.regras && d.regras.length) {
        secao('Condições da garantia');
        d.regras.forEach(function (rg) {
          var linhas = quebrar(rg, fonte, 10, LARG - 14);
          novaPaginaSePreciso(13 * linhas.length + 6);
          y -= 14;
          texto('•', M + 2, y, 10, negrito, VERM);
          linhas.forEach(function (l, i) { texto(l, M + 14, y - i * 13, 10, fonte, ESCURO); });
          y -= (linhas.length - 1) * 13;
        });
      }

      // ----- rodapé em todas as páginas
      var paginas = pdf.getPages();
      paginas.forEach(function (pg, i) {
        pg.drawLine({ start: { x: M, y: M + 14 }, end: { x: W - M, y: M + 14 }, thickness: 0.6, color: LINHA });
        var rod = 'Guarde este certificado e apresente-o junto com o óculos para usar a garantia.';
        pg.drawText(limpo(rod), { x: M, y: M, size: 8.5, font: fonte, color: SUAVE });
        var pg2 = 'Página ' + (i + 1) + ' de ' + paginas.length;
        pg.drawText(limpo(pg2), { x: W - M - fonte.widthOfTextAtSize(limpo(pg2), 8.5), y: M, size: 8.5, font: fonte, color: SUAVE });
      });
      return pdf.save();
    });
  };
})();
