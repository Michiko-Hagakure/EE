<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VoltCalc | Professional Estimator</title>
    <style>
        :root {
            --primary: #2563eb;
            --bg: #f8fafc;
            --text: #0f172a;
            --card: #ffffff;
        }

        body { font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text); margin: 0; padding-bottom: 120px; }
        
        /* Fixed Calculator Header */
        .calculator-header {
            position: sticky;
            top: 0;
            background: var(--text);
            color: white;
            padding: 25px;
            text-align: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            z-index: 1000;
        }

        .total-price { font-size: 2.5rem; font-weight: 800; color: #4ade80; margin: 5px 0; }
        .total-kwh { font-size: 1rem; opacity: 0.8; }

        .container { max-width: 900px; margin: 20px auto; padding: 0 20px; }
        
        .section-title { font-size: 1.2rem; font-weight: 700; margin: 30px 0 15px; color: var(--primary); border-bottom: 2px solid #e2e8f0; padding-bottom: 5px; }

        /* The Grid */
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 15px; }

        /* Interactive Tiles */
        .app-tile {
            background: var(--card);
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 15px;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .app-tile.selected { border-color: var(--primary); background: #eff6ff; }

        .app-header { display: flex; align-items: center; gap: 12px; }
        .icon { font-size: 1.5rem; }
        .name { font-weight: 600; flex-grow: 1; }
        .watts-tag { font-size: 0.7rem; background: #f1f5f9; padding: 2px 6px; border-radius: 4px; }

        /* Edit Controls (Only show when selected) */
        .controls { display: none; padding-top: 10px; border-top: 1px solid #e2e8f0; }
        .app-tile.selected .controls { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

        .control-group label { font-size: 0.7rem; color: #64748b; display: block; }
        .control-group input { width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; padding: 4px; font-size: 0.9rem; }

        .rate-config { background: #fff; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; gap: 20px; align-items: center; }
    </style>
</head>
<body>

<div class="calculator-header">
    <div style="font-size: 0.8rem; text-transform: uppercase;">Estimated Monthly Bill (30 Days)</div>
    <div class="total-price" id="totalPrice">₱ 0.00</div>
    <div class="total-kwh" id="totalKwh">0.00 kWh</div>
</div>

<div class="container">
    <div class="rate-config">
        <div><label>Elec. Rate (₱/kWh): </label><input type="number" id="rate" value="12.00" step="0.1" oninput="calculate()"></div>
        <p style="font-size: 0.8rem; color: #64748b; margin: 0;">*Typical Meralco rate is ~₱11.50 - ₱12.50</p>
    </div>

    <div class="section-title">Major Loads (Cooling & Ref)</div>
    <div class="grid" id="cooling-grid"></div>

    <div class="section-title">Kitchen & Household</div>
    <div class="grid" id="kitchen-grid"></div>

    <div class="section-title">Entertainment & Lighting</div>
    <div class="grid" id="living-grid"></div>
</div>

<script>
    const apps = [
        { cat: 'cooling-grid', name: "Split-Type Aircon (1HP)", w: 900, h: 8, icon: "❄️" },
        { cat: 'cooling-grid', name: "Inverter Refrigerator", w: 120, h: 24, icon: "🧊" },
        { cat: 'cooling-grid', name: "Electric Stand Fan", w: 65, h: 12, icon: "🌀" },
        
        { cat: 'kitchen-grid', name: "Induction Cooker", w: 1500, h: 1, icon: "🍳" },
        { cat: 'kitchen-grid', name: "Microwave Oven", w: 1200, h: 0.2, icon: "⏲️" },
        { cat: 'kitchen-grid', name: "Rice Cooker", w: 600, h: 1, icon: "🍚" },
        { cat: 'kitchen-grid', name: "Automatic Washer", w: 500, h: 1, icon: "🧺" },

        { cat: 'living-grid', name: "Smart TV (50\")", w: 100, h: 6, icon: "📺" },
        { cat: 'living-grid', name: "Gaming Desktop", w: 350, h: 5, icon: "🖥️" },
        { cat: 'living-grid', name: "LED Bulbs (Pack of 5)", w: 45, h: 6, icon: "💡" },
        { cat: 'living-grid', name: "Laptop/Work Station", w: 65, h: 8, icon: "💻" }
    ];

    const selected = new Set();

    function init() {
        apps.forEach((app, i) => {
            const grid = document.getElementById(app.cat);
            const tile = document.createElement('div');
            tile.className = 'app-tile';
            tile.id = `tile-${i}`;
            tile.onclick = (e) => { if(e.target.tagName !== 'INPUT') toggle(i); };
            
            tile.innerHTML = `
                <div class="app-header">
                    <span class="icon">${app.icon}</span>
                    <span class="name">${app.name}</span>
                    <span class="watts-tag">${app.w}W</span>
                </div>
                <div class="controls">
                    <div class="control-group">
                        <label>Qty</label>
                        <input type="number" id="qty-${i}" value="1" min="1" oninput="calculate()">
                    </div>
                    <div class="control-group">
                        <label>Hrs/Day</label>
                        <input type="number" id="hrs-${i}" value="${app.h}" min="0.1" step="0.1" oninput="calculate()">
                    </div>
                </div>
            `;
            grid.appendChild(tile);
        });
    }

    function toggle(index) {
        const tile = document.getElementById(`tile-${index}`);
        if(selected.has(index)) {
            selected.delete(index);
            tile.classList.remove('selected');
        } else {
            selected.add(index);
            tile.classList.add('selected');
        }
        calculate();
    }

    function calculate() {
        let totalKwh = 0;
        const rate = parseFloat(document.getElementById('rate').value) || 0;

        selected.forEach(index => {
            const app = apps[index];
            const q = parseFloat(document.getElementById(`qty-${index}`).value) || 1;
            const h = parseFloat(document.getElementById(`hrs-${index}`).value) || 0;
            // Monthly kWh Formula
            totalKwh += (app.w * q * h * 30) / 1000;
        });

        document.getElementById('totalPrice').innerText = `₱ ${(totalKwh * rate).toLocaleString(undefined, {minimumFractionDigits:2})}`;
        document.getElementById('totalKwh').innerText = `${totalKwh.toFixed(2)} kWh per month`;
    }

    init();
</script>
</body>
</html>