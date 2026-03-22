document.addEventListener('DOMContentLoaded', function() {
    const calendarGrid = document.getElementById('calendar-grid');
    if (!calendarGrid) return;

    const month = calendarGrid.dataset.month;
    const year = calendarGrid.dataset.year;
    const userRole = calendarGrid.dataset.role;

    // Add click handlers to reservation items
    document.querySelectorAll('.reservation-item').forEach(item => {
        item.addEventListener('click', function(e) {
            e.stopPropagation();
            // You can expand this to show reservation details
            console.log('Reservation clicked', this);
        });
    });

    // Add hover effects for days with reservations
    document.querySelectorAll('.calendar-day.has-reservations').forEach(day => {
        day.addEventListener('mouseenter', function() {
            const date = this.dataset.date;
            const reservations = this.querySelectorAll('.reservation-item');
            
            if (reservations.length > 0 && userRole !== 'customer') {
                // Show tooltip with reservation details
                const tooltip = document.createElement('div');
                tooltip.className = 'reservation-tooltip';
                tooltip.innerHTML = Array.from(reservations).map(r => r.innerHTML).join('<br>');
                this.appendChild(tooltip);
            }
        });

        day.addEventListener('mouseleave', function() {
            const tooltip = this.querySelector('.reservation-tooltip');
            if (tooltip) {
                tooltip.remove();
            }
        });
    });

    // Load reservations via AJAX for real-time updates
    function loadReservations(month, year) {
        fetch(`api/get_reservations.php?month=${month}&year=${year}`)
            .then(response => response.json())
            .then(data => {
                updateCalendar(data);
            })
            .catch(error => console.error('Error loading reservations:', error));
    }

    function updateCalendar(reservations) {
        // Update calendar with new reservation data
        // This would refresh the display without page reload
        console.log('Updating calendar with:', reservations);
    }

    // Refresh reservations every 30 seconds (for staff/manager)
    if (userRole === 'staff' || userRole === 'manager') {
        setInterval(() => loadReservations(month, year), 30000);
    }
});