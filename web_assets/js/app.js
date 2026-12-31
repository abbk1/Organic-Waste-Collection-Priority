function initCharts(payload) {
  if (!window.Chart || !payload) return;

  const priority = document.getElementById('priorityChart');
  if (priority) {
    new Chart(priority, {
      type: 'doughnut',
      data: {
        labels: payload.priority.labels,
        datasets: [{
          data: payload.priority.values,
          backgroundColor: ['#198754', '#f4c430', '#fd7e14', '#dc3545'],
          borderColor: '#fff',
          borderWidth: 3
        }]
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } }
      }
    });
  }

  const weather = document.getElementById('weatherChart');
  if (weather) {
    new Chart(weather, {
      type: 'bar',
      data: {
        labels: payload.weather.labels,
        datasets: [{
          data: payload.weather.values,
          backgroundColor: '#0f766e',
          label: 'Predictions'
        }]
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
      }
    });
  }

  const fill = document.getElementById('fillChart');
  if (fill) {
    new Chart(fill, {
      type: 'bar',
      data: {
        labels: payload.fill.labels,
        datasets: [{
          data: payload.fill.values,
          backgroundColor: '#f97316',
          label: 'Fill %'
        }]
      },
      options: {
        indexAxis: 'y',
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, max: 100 },
          y: { ticks: { autoSkip: false } }
        }
      }
    });
  }
}
