// Gera pedidos fictícios para testar a tela sem banco de dados.
// De vez em quando um pedido avança de etapa, para simular o dia a dia.

const nomes = [
  'Maria Aparecida Souza', 'José Carlos Pereira', 'Ana Paula Ferreira', 'João Batista Lima',
  'Francisca Oliveira', 'Antônio Marcos Silva', 'Juliana Costa Ribeiro', 'Carlos Eduardo Alves',
  'Fernanda Rodrigues', 'Paulo Henrique Gomes', 'Luciana Martins', 'Rafael Santos Rocha',
  'Patrícia Almeida', 'Marcos Vinícius Dias', 'Sandra Regina Lopes', 'Lucas Gabriel Moura',
  'Cláudia Barbosa', 'Pedro Augusto Nunes', 'Aline Cristina Melo', 'Roberto Carvalho',
  'Vanessa Teixeira', 'Thiago Mendes', 'Beatriz Cardoso', 'Gustavo Araújo', 'Camila Freitas',
  'Ricardo Monteiro', 'Débora Pinto', 'Eduardo Castro', 'Simone Vieira', 'André Luiz Correia',
];
const lentes = [
  'Multifocal Varilux', 'Visão simples · antirreflexo', 'Multifocal digital', 'Visão simples · Transitions',
  'Bifocal', 'Visão simples · filtro azul', 'Multifocal · fotossensível', 'Ocupacional',
];
const ordem = ['1', '2', '3', '4', '5', '6']; // códigos da tblStatus
const diasTipicos = [1, 6, 1, 1, 6]; // espalhamento de dias por etapa

function diasAtras(n) {
  const d = new Date();
  d.setHours(9 + Math.floor(Math.random() * 8), Math.floor(Math.random() * 60), 0, 0);
  d.setDate(d.getDate() - n);
  return d;
}

let pedidos = null;

function criar() {
  let numero = 18240;
  pedidos = nomes.map((nome, i) => {
    const etapa = i < 4 ? 0 : i < 13 ? 1 : i < 16 ? 2 : i < 21 ? 3 : i < 27 ? 4 : 5;
    const diasEtapa = etapa === 5 ? 0 : Math.floor(Math.random() * (diasTipicos[etapa] * 2.2));
    const diasAntes = [0, 1, 7, 8, 9, 10][etapa] + Math.floor(Math.random() * 2);
    const dataStatus = diasAtras(diasEtapa);
    const dataVenda = diasAtras(diasEtapa + diasAntes);
    const prevista = new Date(dataVenda);
    prevista.setDate(prevista.getDate() + 10);
    return {
      pedido: numero + i * 3,
      cliente: nome,
      status: ordem[etapa],
      data_venda: dataVenda,
      data_status: dataStatus,
      data_prevista: prevista,
      observacao: lentes[i % lentes.length],
      loja: ['Centro', 'Alecrim', 'Shopping'][i % 3],
    };
  });
}

let proximoNumero = 18400;
function avancarAlgum() {
  // de vez em quando entra um pedido novo (para testar o alerta)
  if (Math.random() < 0.3) {
    const i = Math.floor(Math.random() * nomes.length);
    pedidos.push({
      pedido: proximoNumero++, cliente: nomes[i], status: '1',
      data_venda: new Date(), data_status: new Date(), data_prevista: null,
      observacao: lentes[i % lentes.length], loja: ['Centro', 'Alecrim', 'Shopping'][i % 3],
    });
  }
  if (Math.random() > 0.35) return;
  const ativos = pedidos.filter((p) => p.status !== '6');
  const p = ativos[Math.floor(Math.random() * ativos.length)];
  p.status = ordem[ordem.indexOf(p.status) + 1];
  p.data_status = new Date();
}

function linhasDemo() {
  if (!pedidos) criar();
  else avancarAlgum();
  return pedidos.map((p) => ({ ...p }));
}

module.exports = { linhasDemo };
