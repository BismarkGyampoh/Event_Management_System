document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('organizer-sales-chart');
    if (!canvas || typeof Chart === 'undefined') return;

    const labels = JSON.parse(canvas.dataset.labels);
    const revenue = JSON.parse(canvas.dataset.revenue);
    const tickets = JSON.parse(canvas.dataset.tickets);

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    type: 'line',
                    label: 'Verified revenue (GHS)',
                    data: revenue,
                    borderColor: '#198754',
                    backgroundColor: '#198754',
                    yAxisID: 'revenue',
                    tension: 0.25
                },
                {
                    label: 'Tickets sold',
                    data: tickets,
                    backgroundColor: '#0d6efd',
                    yAxisID: 'tickets'
                }
            ]
        },
        options: {
            responsive: true,
            interaction: { mode: 'index', intersect: false },
            scales: {
                revenue: {
                    type: 'linear',
                    position: 'left',
                    beginAtZero: true,
                    title: { display: true, text: 'GHS' }
                },
                tickets: {
                    type: 'linear',
                    position: 'right',
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    grid: { drawOnChartArea: false },
                    title: { display: true, text: 'Tickets' }
                }
            }
        }
    });
});
