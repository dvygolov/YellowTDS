function typeText(text, element) {
    let index = 0;
    let isTyping = true;
    element.textContent = '';
    let animationRunning = true;
    
    function animate() {
        if (!animationRunning) return;
        
        if (isTyping) {
            if (index < text.length) {
                element.textContent += text.charAt(index);
                index++;
                setTimeout(animate, 100);
            } else {
                setTimeout(() => {
                    if (!animationRunning) return;
                    isTyping = false;
                    animate();
                }, 1000);
            }
        } else {
            if (index > 0) {
                element.textContent = text.substring(0, index - 1);
                index--;
                setTimeout(animate, 50);
            } else {
                setTimeout(() => {
                    if (!animationRunning) return;
                    isTyping = true;
                    animate();
                }, 500);
            }
        }
    }
    
    animate();
    
    // Return a cleanup function
    return () => {
        animationRunning = false;
        element.textContent = '';
    };
}

function getHeaderDateConfig() {
    const configNode = document.getElementById('headerDateConfig');
    if (!configNode) return null;

    try {
        return JSON.parse(configNode.textContent);
    } catch (error) {
        console.error('Failed to parse header date config', error);
        return null;
    }
}

function parseHeaderDate(value) {
    const match = /^(\d{2})\.(\d{2})\.(\d{2})$/.exec(value || '');
    if (!match) return null;

    const day = Number(match[1]);
    const month = Number(match[2]);
    const year = 2000 + Number(match[3]);
    const date = new Date(year, month - 1, day);
    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) {
        return null;
    }
    return date;
}

function getHeaderToday(config) {
    const today = parseHeaderDate(config?.today);
    if (today) return today;

    const now = new Date();
    return new Date(now.getFullYear(), now.getMonth(), now.getDate());
}

function isSameCalendarDay(a, b) {
    return a instanceof Date && b instanceof Date
        && a.getFullYear() === b.getFullYear()
        && a.getMonth() === b.getMonth()
        && a.getDate() === b.getDate();
}

function getInitialHeaderRange(config) {
    const start = parseHeaderDate(config?.startDate);
    if (!start) return null;

    const end = parseHeaderDate(config?.endDate) || start;
    return [start, end];
}

function matchesInitialHeaderRange(selectedDates, config) {
    if (selectedDates.length !== 2) return false;

    const initialRange = getInitialHeaderRange(config);
    return !!initialRange
        && isSameCalendarDay(selectedDates[0], initialRange[0])
        && isSameCalendarDay(selectedDates[1], initialRange[1]);
}

function updateCalendarResetButton(instance, config) {
    const button = instance.calendarContainer?.querySelector('.flatpickr-reset-btn');
    if (!button) return;

    const today = getHeaderToday(config);
    const selectedDates = instance.selectedDates || [];
    const isToday = selectedDates.length === 2
        && isSameCalendarDay(selectedDates[0], today)
        && isSameCalendarDay(selectedDates[1], today);
    button.classList.toggle('is-hidden', isToday);
}

function buildCalendarResetButton(instance, config) {
    if (!instance || !instance.calendarContainer || !config || !config.enabled) return;

    const months = instance.calendarContainer.querySelector('.flatpickr-months');
    if (!months) return;

    let button = months.querySelector('.flatpickr-reset-btn');
    if (!button) {
        button = document.createElement('button');
        button.type = 'button';
        button.className = 'flatpickr-reset-btn';
        button.title = 'Reset to today';
        button.setAttribute('aria-label', 'Reset date range to today');
        button.innerHTML = '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>';
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            const today = getHeaderToday(config);
            update_datepicker_dates([today, today]);
        });
        months.appendChild(button);
    }

    updateCalendarResetButton(instance, config);
}

function bindCalendarMonthWheel(instance, config) {
    if (!instance || !instance.calendarContainer || !config || !config.enabled) return;

    const container = instance.calendarContainer;
    if (container.dataset.monthWheelBound === 'true') return;
    container.dataset.monthWheelBound = 'true';

    let accumulatedDelta = 0;
    let resetTimer = null;

    container.addEventListener('wheel', (event) => {
        if (event.ctrlKey || !instance.isOpen) return;

        event.preventDefault();
        event.stopPropagation();

        const primaryDelta = Math.abs(event.deltaY) >= Math.abs(event.deltaX) ? event.deltaY : event.deltaX;
        const scale = event.deltaMode === 1 ? 16 : (event.deltaMode === 2 ? container.clientHeight : 1);
        const delta = primaryDelta * scale;

        if (accumulatedDelta !== 0 && Math.sign(accumulatedDelta) !== Math.sign(delta)) {
            accumulatedDelta = 0;
        }
        accumulatedDelta += delta;

        clearTimeout(resetTimer);
        resetTimer = setTimeout(() => {
            accumulatedDelta = 0;
        }, 160);

        if (Math.abs(accumulatedDelta) < 50) return;

        const direction = accumulatedDelta > 0 ? 1 : -1;
        accumulatedDelta = 0;
        instance.changeMonth(direction, true);
    }, { passive: false });
}

function buildTimezoneFooter(instance, config) {
    if (!instance || !instance.calendarContainer || !config || !config.enabled) return;

    let footer = instance.calendarContainer.querySelector('.flatpickr-tz-footer');
    if (!footer) {
        footer = document.createElement('div');
        footer.className = 'flatpickr-tz-footer';
        footer.innerHTML = `
            <label class="flatpickr-tz-label" for="flatpickr-timezone-select">Timezone</label>
            <select id="flatpickr-timezone-select" class="flatpickr-tz-select"></select>
        `;
        instance.calendarContainer.appendChild(footer);
    }

    const select = footer.querySelector('.flatpickr-tz-select');
    const selectedTimezone = config.pendingTimezone || config.timezone;

    if (!select.dataset.initialized) {
        const options = config.options || [];
        options.forEach((option) => {
            const optionNode = document.createElement('option');
            optionNode.value = option.value;
            optionNode.textContent = option.label;
            select.appendChild(optionNode);
        });
        select.dataset.initialized = 'true';
    }

    select.value = selectedTimezone;
    select.disabled = !!config.savingTimezone;

    if (!select.dataset.bound) {
        select.addEventListener('change', async () => {
            await saveTimezoneSetting(select.value, config, select);
        });
        select.dataset.bound = 'true';
    }
}

async function saveTimezoneSetting(timezone, config, select) {
    if (!timezone || timezone === config.timezone || config.savingTimezone) {
        return;
    }

    config.savingTimezone = true;
    config.pendingTimezone = timezone;
    if (select) select.disabled = true;

    try {
        let response;
        if (config.scope === 'campaign' && config.campId !== null && config.campId !== undefined) {
            response = await fetch(`campeditor.php?action=save&campId=${config.campId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ statistics: { timezone } }),
            });
        } else {
            response = await fetch('commonseditor.php?action=savetimezone', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({ timezone }).toString(),
            });
        }

        const result = await response.json();
        if (result.error) {
            throw new Error(result.result || 'Failed to save timezone');
        }

        window.location.reload();
    } catch (error) {
        alert('Error saving timezone: ' + error.message);
        config.pendingTimezone = config.timezone;
        if (select) {
            select.value = config.timezone;
            select.disabled = false;
        }
    } finally {
        config.savingTimezone = false;
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const headerDateConfig = getHeaderDateConfig();
    if (headerDateConfig?.enabled && document.getElementById('litepicker')) {
        const initialRange = getInitialHeaderRange(headerDateConfig);
        const flatpickrOptions = {
            dateFormat: 'd.m.y',
            mode: 'range',
            onReady: function(selectedDates, dateStr, instance) {
                buildTimezoneFooter(instance, headerDateConfig);
                buildCalendarResetButton(instance, headerDateConfig);
                bindCalendarMonthWheel(instance, headerDateConfig);
                const endDate = selectedDates[selectedDates.length - 1];
                if (endDate) instance.jumpToDate(endDate);
            },
            onOpen: function(selectedDates, dateStr, instance) {
                buildTimezoneFooter(instance, headerDateConfig);
                buildCalendarResetButton(instance, headerDateConfig);
                bindCalendarMonthWheel(instance, headerDateConfig);
                const endDate = selectedDates[selectedDates.length - 1] || getHeaderToday(headerDateConfig);
                instance.jumpToDate(endDate);
            },
            onChange: function(selectedDates, dateStr, instance) {
                buildCalendarResetButton(instance, headerDateConfig);
            },
            onMonthChange: function(selectedDates, dateStr, instance) {
                buildTimezoneFooter(instance, headerDateConfig);
                buildCalendarResetButton(instance, headerDateConfig);
            },
            onYearChange: function(selectedDates, dateStr, instance) {
                buildTimezoneFooter(instance, headerDateConfig);
                buildCalendarResetButton(instance, headerDateConfig);
            },
            onClose: function(selectedDates, dateStr, instance) {
                buildTimezoneFooter(instance, headerDateConfig);
                buildCalendarResetButton(instance, headerDateConfig);
                if (selectedDates.length < 2) return;
                if (matchesInitialHeaderRange(selectedDates, headerDateConfig)) return;
                update_datepicker_dates(selectedDates);
            }
        };
        if (initialRange) flatpickrOptions.defaultDate = initialRange;
        flatpickr('#litepicker', flatpickrOptions);
    }

    const updateBasesLink = document.getElementById('updateBases');
    const loadingAnimation = document.getElementById('loadingAnimation');
    const updateOverlay = document.getElementById('updateOverlay');
    const typingText = document.getElementById('typing-text');
    let typingCleanup = null;

    if (updateBasesLink) {
        updateBasesLink.addEventListener('click', async function(e) {
            e.preventDefault();
            loadingAnimation.style.display = 'inline';
            updateOverlay.style.display = 'flex';
            const rainCleanup = setupMatrixRain();
            typingCleanup = typeText('GEOBASES UPDATING...', typingText);

            try {
                const response = await fetch('../bases/update.php');
                const jsr = await response.json();
                if (!jsr.error) {
                    alert('Update SUCCESSFULL:\n' + jsr.result);
                    location.reload();
                } else {
                    alert('Error updating geobases:\n' + jsr.result);
                }
            } catch (error) {
                alert('Error updating geobases:\n' + error);
            } finally {
                rainCleanup();
                if (typingCleanup) typingCleanup();
                loadingAnimation.style.display = 'none';
                updateOverlay.style.display = 'none';
            }
        });
    }
});

async function sendAutoupdateRequest(action) {
    const response = await fetch('autoupdate.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=${action}`
    });
    return await response.json();
}

function update_datepicker_dates(selectedDates) {
    function formatDate(date) {
        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = String(date.getFullYear()).slice(-2);
        return `${day}.${month}.${year}`;
    }
    let searchParams = new URLSearchParams(window.location.search);
    let d1 = formatDate(selectedDates[0]);
    let d2 = formatDate(selectedDates[1]);
    searchParams.set('startdate', d1);
    searchParams.set('enddate', d2);
    location.search = searchParams.toString();
}
