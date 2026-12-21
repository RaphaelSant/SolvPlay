/** Gráficos do admin (Chart.js carregado sob demanda). */
export default (config) => ({
    _chart: null,
    async init() {
        const { Chart, registerables } = await import('chart.js');
        Chart.register(...registerables);
        Chart.defaults.font.family = "'Instrument Sans', sans-serif";
        Chart.defaults.color = '#4B5565';
        const ctx = this.$refs.canvas.getContext('2d');
        this._chart = new Chart(ctx, {
            type: config.type || 'line',
            data: config.data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: config.legend ?? true, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
                scales:
                    config.type === 'doughnut'
                        ? {}
                        : {
                              x: { grid: { display: false }, ticks: { maxTicksLimit: 10 } },
                              y: { beginAtZero: true, grid: { color: '#E3E8EF' }, ticks: { callback: (v) => (config.money ? `R$ ${v.toLocaleString('pt-BR')}` : v) } },
                          },
                ...(config.options || {}),
            },
        });
    },
    destroy() {
        this._chart?.destroy();
    },
});
