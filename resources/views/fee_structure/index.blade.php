<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>LVN School - Online Fee Payment</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 18px 14px 40px;
            background-color: #f1f5f9;
            color: #0f172a;
            font-size: 13.5px;
            line-height: 1.45;
            -webkit-font-smoothing: antialiased;
            -webkit-tap-highlight-color: transparent;
        }

        .index_page {
            max-width: 960px;
            margin: 0 auto;
        }

        /* Compact Top Navigation & Search Bar (Desktop + Mobile App Header) */
        .topbar {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }

        .topbar--hero {
            flex-direction: column;
            align-items: stretch;
            max-width: 480px;
            margin: 32px auto 16px;
            padding: 26px 24px;
            text-align: center;
            gap: 18px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }

        .topbar--hero .brand-block {
            flex-direction: column;
            gap: 10px;
        }

        .topbar--hero .brand-mark {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            font-size: 20px;
        }

        .topbar--hero .brand-title {
            font-size: 18px;
        }

        .topbar--hero .brand-subtitle {
            font-size: 13px;
        }

        .topbar--hero .search-form {
            width: 100%;
            flex-direction: column;
            gap: 10px;
        }

        .topbar--hero .search-input-wrap {
            width: 100%;
        }

        .topbar--hero .search-form input[type="text"] {
            height: 44px;
            font-size: 15px;
        }

        .topbar--hero .btn-search {
            width: 100%;
            height: 44px;
            justify-content: center;
            font-size: 14.5px;
        }

        .hero-helper {
            font-size: 12px;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .brand-block {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand-mark {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background-color: #0f172a;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
        }

        .brand-title {
            margin: 0;
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: -0.01em;
            line-height: 1.2;
        }

        .brand-subtitle {
            margin: 1px 0 0;
            font-size: 11.5px;
            color: #64748b;
            font-weight: 500;
        }

        .search-form {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            flex: 0 1 auto;
        }

        .search-input-wrap {
            position: relative;
            width: 240px;
        }

        .search-input-wrap i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 13px;
            pointer-events: none;
        }

        .search-form input[type="text"] {
            width: 100%;
            height: 38px;
            padding: 0 10px 0 34px;
            font-size: 13.5px;
            font-weight: 500;
            font-family: inherit;
            color: #0f172a;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s, background-color 0.15s;
        }

        .search-form input[type="text"]:focus {
            border-color: #1e40af;
            background-color: #ffffff;
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.12);
        }

        .btn-search {
            height: 38px;
            padding: 0 16px;
            font-size: 13.5px;
            font-weight: 600;
            font-family: inherit;
            background-color: #0f172a;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            transition: background-color 0.15s;
        }

        .btn-search:hover {
            background-color: #1e293b;
        }

        /* Alerts */
        .alert-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 11px 14px;
            border-radius: 10px;
            margin-bottom: 12px;
            font-size: 13px;
            flex-wrap: wrap;
        }

        .alert-error {
            max-width: 960px;
            margin: 0 auto 12px;
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            border-left: 3px solid #dc2626;
            color: #991b1b;
            font-weight: 500;
        }

        .topbar--hero + .alert-error {
            max-width: 480px;
        }

        .alert-warning-card {
            background-color: #fffbeb;
            border: 1px solid #fde68a;
            border-left: 4px solid #d97706;
            color: #78350f;
            padding: 14px 16px;
            border-radius: 12px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        .btn-pay-prev {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            background-color: #b45309;
            color: #ffffff;
            text-decoration: none;
            font-weight: 600;
            font-size: 13.5px;
            min-height: 40px;
            padding: 8px 18px;
            border-radius: 8px;
            transition: background-color 0.15s;
        }

        .btn-pay-prev:hover {
            background-color: #92400e;
        }

        /* Compact Student Summary Card / Strip */
        .student-strip {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #1e40af;
            border-radius: 12px;
            padding: 12px 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        }

        .student-meta-group {
            display: flex;
            align-items: center;
            gap: 24px;
            flex-wrap: wrap;
        }

        .student-meta-item {
            display: flex;
            flex-direction: column;
        }

        .meta-label {
            font-size: 10.5px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            line-height: 1.2;
        }

        .student-meta-item h2,
        .student-meta-item h3 {
            margin: 2px 0 0;
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.3;
        }

        .verified-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11.5px;
            font-weight: 600;
            color: #047857;
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            padding: 4px 10px;
            border-radius: 999px;
        }

        /* Compact Lump-sum Bar */
        .lumpsum-banner {
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 12px;
            padding: 11px 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .blink-text {
            margin: 0;
            color: #065f46;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .promo-pill {
            background-color: #059669;
            color: #ffffff;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            flex-shrink: 0;
        }

        .lum-button {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .lum-button form {
            margin: 0;
            display: inline-block;
        }

        .lum-button1 {
            color: #ffffff;
            font-size: 12.5px;
            font-weight: 600;
            font-family: inherit;
            min-height: 34px;
            padding: 6px 14px;
            background-color: #059669;
            border: 1px solid #059669;
            border-radius: 7px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            transition: background-color 0.15s;
        }

        .lum-button1:hover {
            background-color: #047857;
        }

        .btn-lum-reset {
            background-color: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
        }

        .btn-lum-reset:hover {
            background-color: #f8fafc;
            color: #0f172a;
        }

        /* Compact Table Card (Desktop) */
        .table-card {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            margin-bottom: 12px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }

        .table-card-header {
            padding: 10px 16px;
            border-bottom: 1px solid #e2e8f0;
            background-color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .table-card-title {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .table-card-hint {
            font-size: 11.5px;
            color: #64748b;
            font-weight: 500;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table.ledger-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            background-color: #ffffff;
            margin: 0;
        }

        col.col-w-select { width: 7%; }
        col.col-w-account { width: 23%; }
        col.col-w-term { width: 10%; }
        col.col-w-fees { width: 22%; }
        col.col-w-due { width: 13%; }
        col.col-w-paid { width: 12%; }
        col.col-w-remaining { width: 13%; }

        thead {
            background-color: #f8fafc;
        }

        thead th {
            padding: 9px 12px;
            text-align: left;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }

        tbody tr {
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.12s;
        }

        tbody tr:last-child {
            border-bottom: none;
        }

        tbody tr:hover {
            background-color: #f8fafc;
        }

        tbody td {
            padding: 9px 12px;
            text-align: left;
            font-size: 13px;
            color: #1e293b;
            vertical-align: middle;
        }

        .num-col {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        td.col-fees.num-col {
            white-space: normal;
        }

        .center-col {
            text-align: center !important;
        }

        .mobile-bus-label {
            display: none;
        }

        .term-chip {
            display: inline-block;
            background-color: #f1f5f9;
            border: 1px solid #e2e8f0;
            color: #334155;
            padding: 1px 7px;
            border-radius: 5px;
            font-size: 11.5px;
            font-weight: 600;
            white-space: nowrap;
        }

        .highlight-2 {
            font-weight: 600;
            color: #0f172a;
        }

        .highlight-2 s {
            color: #94a3b8;
            margin-right: 4px;
            font-weight: 400;
        }

        .highlight-4 {
            color: #b91c1c;
            font-weight: 500;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        thead th.highlight-4,
        thead th.highlight-3,
        thead th.highlight-1 {
            color: #475569;
        }

        .highlight-3 {
            color: #475569;
            font-weight: 500;
        }

        .highlight-1 {
            color: #047857;
            font-weight: 700;
        }

        .fee-tag-discount {
            display: inline-block;
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
            font-size: 10.5px;
            font-weight: 600;
            padding: 1px 6px;
            border-radius: 4px;
            margin-left: 5px;
        }

        .fee-tag-late {
            display: inline-block;
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            font-size: 10.5px;
            font-weight: 600;
            padding: 1px 6px;
            border-radius: 4px;
            margin-left: 5px;
        }

        .fee-tag-waived {
            display: inline-block;
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #047857;
            font-size: 10.5px;
            font-weight: 600;
            padding: 1px 6px;
            border-radius: 4px;
            margin-left: 5px;
        }

        .fee-checkbox {
            width: 17px;
            height: 17px;
            accent-color: #1e40af;
            cursor: pointer;
            vertical-align: middle;
        }

        /* Checkout Bar */
        .checkout-card {
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 12px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
        }

        .remaining_cls {
            margin: 0;
            display: flex;
            align-items: baseline;
            gap: 10px;
            flex-wrap: wrap;
        }

        .total-label {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .total-amount-display {
            font-size: 22px;
            font-weight: 700;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
            letter-spacing: -0.02em;
        }

        .checkout-actions {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }

        .secure-note {
            font-size: 11.5px;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .mobile-secure-footer {
            display: none;
        }

        button#submitFeesButton {
            margin: 0;
            height: 40px;
            padding: 0 24px;
            background-color: #059669;
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            transition: background-color 0.15s, transform 0.1s;
        }

        button#submitFeesButton:hover {
            background-color: #047857;
        }

        button#submitFeesButton:active {
            transform: scale(0.98);
        }

        /* =========================================================
           MOBILE-FIRST APP EXPERIENCE (< 768px)
           ========================================================= */
        @media (max-width: 767px) {
            body {
                padding: 10px 12px 24px;
                background-color: #f1f5f9;
            }

            body.has-checkout-dock {
                padding-bottom: calc(92px + env(safe-area-inset-bottom));
            }

            /* App Header */
            .topbar {
                padding: 11px 12px;
                gap: 10px;
                border-radius: 12px;
            }

            .topbar--hero {
                margin: 16px auto 14px;
                padding: 22px 18px;
            }

            .brand-mark {
                width: 32px;
                height: 32px;
                font-size: 14px;
            }

            .brand-title {
                font-size: 14.5px;
            }

            .brand-subtitle {
                font-size: 11px;
            }

            .search-form {
                width: 100%;
            }

            .search-input-wrap {
                flex: 1 1 auto;
                width: auto;
            }

            .search-form input[type="text"] {
                height: 40px;
                font-size: 14px;
            }

            .btn-search {
                height: 40px;
                padding: 0 16px;
                font-size: 13.5px;
            }

            /* Student App Card */
            .student-strip {
                padding: 12px 14px;
                border-radius: 12px;
                gap: 10px;
                align-items: flex-start;
            }

            .student-meta-group {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 10px 14px;
                width: 100%;
            }

            .student-meta-item:first-child {
                grid-column: 1 / -1;
                padding-bottom: 8px;
                border-bottom: 1px solid #f1f5f9;
            }

            .student-meta-item:first-child h2 {
                font-size: 15.5px;
            }

            .verified-tag {
                font-size: 11px;
                padding: 3px 9px;
            }

            /* Previous Dues Mobile */
            .alert-warning-card {
                flex-direction: column;
                align-items: stretch;
            }

            .btn-pay-prev {
                width: 100%;
                height: 44px;
            }

            /* Lump-Sum Mobile */
            .lumpsum-banner {
                padding: 12px 14px;
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
            }

            .lum-button {
                display: grid;
                grid-template-columns: 1fr auto;
                gap: 8px;
            }

            .lum-button form {
                display: flex;
            }

            .lum-button1 {
                width: 100%;
                min-height: 38px;
                font-size: 13px;
            }

            /* Transform Fee Tables into Native Mobile Cards */
            .table-card {
                background-color: transparent;
                border: none;
                border-radius: 0;
                box-shadow: none;
                overflow: visible;
                margin-bottom: 14px;
            }

            .table-card-header {
                background-color: transparent;
                border-bottom: none;
                padding: 4px 2px 8px;
            }

            .table-card-title {
                font-size: 14px;
            }

            .table-responsive {
                overflow: visible;
            }

            table.ledger-table,
            table.ledger-table tbody,
            table.ledger-table tr,
            table.ledger-table td {
                display: block;
                width: 100%;
            }

            table.ledger-table {
                background-color: transparent;
            }

            table.ledger-table colgroup {
                display: none;
            }

            table.ledger-table thead {
                display: none;
            }

            table.ledger-table tbody tr {
                display: flex;
                flex-wrap: wrap;
                align-items: flex-start;
                background-color: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                padding: 12px 14px;
                margin-bottom: 10px;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
            }

            table.ledger-table tbody tr:hover {
                background-color: #ffffff;
            }

            table.ledger-table tbody tr:has(.fee-checkbox:checked) {
                border-color: #93c5fd;
                background-color: #f8fafc;
            }

            table.ledger-table tbody td {
                border: none;
                padding: 0;
            }

            table.ledger-table tbody td.col-select {
                order: 1;
                width: 34px;
                flex: 0 0 34px;
                padding-top: 1px;
                text-align: left !important;
            }

            .fee-checkbox {
                width: 21px;
                height: 21px;
            }

            table.ledger-table tbody td.col-account {
                order: 2;
                flex: 1 1 130px;
                padding-right: 10px;
                font-size: 14px;
                font-weight: 700 !important;
                color: #0f172a;
                line-height: 1.3;
            }

            table.ledger-table tbody td.col-remaining {
                order: 3;
                width: auto;
                margin-left: auto;
                text-align: right !important;
                font-size: 15.5px;
                font-weight: 700;
                color: #047857;
                line-height: 1.2;
            }

            table.ledger-table tbody td.col-remaining::before {
                content: attr(data-label);
                display: block;
                font-size: 9.5px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.05em;
                color: #64748b;
                margin-bottom: 1px;
            }

            table.ledger-table tbody td.col-term {
                order: 4;
                width: 100%;
                padding: 4px 0 0 34px;
                text-align: left !important;
            }

            table.ledger-table tbody td.col-bus-title {
                order: 2;
                width: auto;
                flex: 1 1 130px;
                padding: 1px 10px 0 0;
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 6px;
            }

            .mobile-bus-label {
                display: inline-block;
                font-size: 14px;
                font-weight: 700;
                color: #0f172a;
            }

            table.ledger-table tbody td.col-fees,
            table.ledger-table tbody td.col-due,
            table.ledger-table tbody td.col-paid {
                order: 5;
                margin-top: 10px;
                padding-top: 9px;
                border-top: 1px dashed #e2e8f0;
                font-size: 12.5px;
                text-align: left !important;
                white-space: normal;
            }

            table.ledger-table tbody td.col-fees {
                flex: 1.25 1 38%;
                padding-right: 6px;
            }

            table.ledger-table tbody td.col-due {
                flex: 1 1 32%;
                padding-right: 6px;
            }

            table.ledger-table tbody td.col-paid {
                flex: 0.9 1 26%;
                text-align: right !important;
            }

            table.ledger-table tbody td.col-fees::before,
            table.ledger-table tbody td.col-due::before,
            table.ledger-table tbody td.col-paid::before {
                content: attr(data-label);
                display: block;
                font-size: 9.5px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.05em;
                color: #64748b;
                margin-bottom: 2px;
            }

            .fee-tag-discount,
            .fee-tag-late,
            .fee-tag-waived {
                display: inline-block;
                margin-left: 0;
                margin-top: 3px;
            }

            /* Mobile Security Badge inline below cards */
            .mobile-secure-footer {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                font-size: 11.5px;
                color: #64748b;
                padding: 4px 0 8px;
            }

            /* Sticky Bottom App Payment Dock */
            .checkout-card {
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                z-index: 100;
                background-color: #ffffff;
                border: none;
                border-top: 1px solid #cbd5e1;
                border-radius: 16px 16px 0 0;
                padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
                box-shadow: 0 -4px 20px rgba(15, 23, 42, 0.12);
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                flex-wrap: nowrap;
            }

            .checkout-card .secure-note {
                display: none;
            }

            .remaining_cls {
                flex-direction: column;
                align-items: flex-start;
                gap: 1px;
                min-width: 0;
            }

            .total-label {
                font-size: 10.5px;
            }

            .total-amount-display {
                font-size: 20px;
                line-height: 1.15;
            }

            .checkout-actions {
                flex-shrink: 0;
            }

            button#submitFeesButton {
                height: 46px;
                min-width: 146px;
                padding: 0 22px;
                font-size: 14.5px;
                font-weight: 700;
                border-radius: 10px;
                box-shadow: 0 2px 8px rgba(5, 150, 105, 0.28);
            }
        }
    </style>
</head>
<body class="{{ isset($fee_structure) ? 'has-checkout-dock' : '' }}">
    @php
        $hasStudentView = isset($fee_structure) || (isset($remainingAmount) && $remainingAmount > 0);
    @endphp
    <section class="index_page">
        <!-- Top App Bar / Lookup Card -->
        <div class="topbar {{ !$hasStudentView ? 'topbar--hero' : '' }}">
            <div class="brand-block">
                <span class="brand-mark"><i class="fa fa-university"></i></span>
                <div>
                    <h1 class="brand-title">LVN School Fee Portal</h1>
                    <p class="brand-subtitle">
                        @if(!$hasStudentView)
                            Enter Scholar Number to view fees &amp; pay securely online
                        @else
                            Online Fee Installments &amp; Payment
                        @endif
                    </p>
                </div>
            </div>
            <form class="search-form" action="{{ route('fee-structure.search') }}" method="POST">
                @csrf
                <div class="search-input-wrap">
                    <i class="fa fa-search"></i>
                    <input type="text" name="scholar_id" placeholder="Scholar Number (e.g. 8133)" value="{{ $student->scholar_no ?? '' }}" required>
                </div>
                <button type="submit" class="btn-search">
                    @if(!$hasStudentView)
                        View Fee Details
                    @else
                        Search
                    @endif
                </button>
            </form>
            @if(!$hasStudentView)
                <div class="hero-helper">
                    <i class="fa fa-shield-alt" style="color: #059669;"></i> Fast &amp; secure payment via UPI
                </div>
            @endif
        </div>

        @if(isset($remainingAmount) && $remainingAmount>0)
            <div class="alert-warning-card">
                <div>
                    <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #b45309;">Previous Session Dues</div>
                    <div style="font-size: 15px; font-weight: 700; margin-top: 2px;">
                        Remaining Amount From Previous Session: &#8377;{{ number_format($remainingAmount, 2) }}
                    </div>
                </div>
                <a class="btn-pay-prev" href="https://school.lvnindore.org.in/custom-payment?previouspending=true&scholar_id={{ $student->scholar_no }}">
                    <i class="fa fa-credit-card"></i> Pay Now
                </a>
            </div>
        @else
            @if(session('error'))
                <div class="alert-banner alert-error">
                    <span><i class="fa fa-exclamation-circle" style="margin-right: 6px;"></i> {{ session('error') }}</span>
                </div>
            @endif

            @if(isset($fee_structure))
                <!-- Student Details Card / Strip -->
                <div class="student-strip">
                    <div class="student-meta-group">
                        <div class="student-meta-item">
                            <span class="meta-label">Student Name</span>
                            <h2>{{ $student->student_name }}</h2>
                        </div>
                        <div class="student-meta-item">
                            <span class="meta-label">Scholar No.</span>
                            <h3>{{ $student->scholar_no }}</h3>
                        </div>
                        @php
                            $primaryFee = $fee_structure->last();
                            $displayClassRaw = trim((string) ($student->class_name ?? '')) !== ''
                                ? $student->class_name
                                : ($primaryFee->class_name ?? '');
                            $displayClassFormatted = \App\Academic\AcademicHelper::toRoman($displayClassRaw) ?: $displayClassRaw;
                        @endphp
                        <div class="student-meta-item">
                            <span class="meta-label">Class</span>
                            <h3>{{ $displayClassFormatted }}</h3>
                        </div>
                    </div>
                    <span class="verified-tag"><i class="fa fa-check-circle"></i> Active Ledger</span>
                </div>

                @php
                    $currentDate = \Carbon\Carbon::now();
                    $cutOffDate = \Carbon\Carbon::createFromDate($currentDate->year, 6, 30)->endOfDay();
                @endphp

                @if($currentDate->lessThanOrEqualTo($cutOffDate))
                    @if($record_found_feesreciept_challan == 0)
                        <div class="lumpsum-banner">
                            <p class="blink-text">
                                <span class="promo-pill">10% Off</span>
                                Tuition fee discount available on Lump-Sum payment
                            </p>
                            <div class="lum-button">
                                <form action="{{ route('fee-structure.search') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="scholar_id" value="{{ $student->scholar_no ?? '' }}" required>
                                    <input type="hidden" name="lum" value="1" required>
                                    <button type="submit" class="lum-button1"><i class="fa fa-check"></i> Apply Lump-Sum</button>
                                </form>
                                <form action="{{ route('fee-structure.search') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="scholar_id" value="{{ $student->scholar_no ?? '' }}" required>
                                    <button type="submit" class="lum-button1 btn-lum-reset"><i class="fa fa-undo"></i> Reset</button>
                                </form>
                            </div>
                        </div>
                    @endif
                @endif

                <!-- Academic / Tuition Fees -->
                <div class="table-card">
                    <div class="table-card-header">
                        <span class="table-card-title"><i class="fa fa-file-invoice" style="color: #1e40af;"></i> Tuition &amp; Academic Fees</span>
                        <span class="table-card-hint">Tap to select installments</span>
                    </div>
                    <div class="table-responsive">
                        <table class="ledger-table">
                            <colgroup>
                                <col class="col-w-select">
                                <col class="col-w-account">
                                <col class="col-w-term">
                                <col class="col-w-fees">
                                <col class="col-w-due">
                                <col class="col-w-paid">
                                <col class="col-w-remaining">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="center-col">Select</th>
                                    <th>Account Name</th>
                                    <th class="center-col">Term</th>
                                    <th class="num-col">Fees</th>
                                    <th class="highlight-4 center-col">Due Date</th>
                                    <th class="highlight-3 num-col">Paid</th>
                                    <th class="highlight-1 num-col">Remaining</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($fee_final_data as $key => $fee)
                                    @if(($fee['remaining_amount'] ?? $fee['fees']) > 0 && stripos($fee['account_name'] ?? '', 'bus') === false)
                                    <tr>
                                        <td class="col-select center-col">
                                            @if(($fee['remaining_amount'] ?? $fee['fees']) > 0)
                                                <input type="checkbox" class="fee-checkbox" data-term="{{ $fee['term'] }}"
                                                    data-account-name="{{ $fee['account_name'] }}"
                                                    data-allocated-amount="{{ $fee['allocatedAmount'] ?? 0 }}"
                                                    data-remaining-amount="{{ $fee['remaining_amount'] ?? $fee['fees'] }}"
                                                    data-late-fee="{{ $fee['late_fee'] ?? 0 }}"
                                                    data-discount="{{ $fee['percentage'] ?? 0 }}"
                                                    value="{{ $fee['remaining_amount'] ?? $fee['fees'] }}"
                                                    @if($lum_checked ==1 && $record_found_feesreciept_challan==0)
                                                        checked="true"
                                                        disabled="disabled"
                                                    @endif
                                                    >
                                            @endif
                                        </td>
                                        <td class="col-account" style="font-weight: 600;">{{ $fee['account_name'] ?? '' }}</td>
                                        <td class="col-term center-col"><span class="term-chip">{{ $fee['term'] ?? '' }}</span></td>
                                        @if(($fee['dis_applies_flag'] ?? -1) > 0)
                                        <td class="col-fees highlight-2 num-col" data-label="Total Fee"><s>{{ $fee['orig_fees'] ?? "" }}</s> &#8377;{{ $fee['fees'] ?? "" }} <span class="fee-tag-discount">-{{ $fee['percentage'] }}%</span></td>
                                        @elseif(!empty($fee['adjustment_tag']))
                                        <td class="col-fees highlight-2 num-col" data-label="Total Fee"><s>{{ $fee['orig_fees'] ?? "" }}</s> &#8377;{{ $fee['fees'] ?? "" }} <span class="fee-tag-discount">{{ $fee['adjustment_tag'] }}</span></td>
                                        @elseif(($fee['late_fee_flag'] ?? -1) > 0)
                                        <td class="col-fees highlight-2 num-col" data-label="Total Fee"><s>{{ $fee['orig_fees'] ?? "" }}</s> &#8377;{{ $fee['fees'] ?? "" }} <span class="fee-tag-late">+&#8377;{{ $fee['late_fee'] }} Late</span></td>
                                        @elseif(!empty($fee['late_fee_waived_flag']))
                                        <td class="col-fees highlight-2 num-col" data-label="Total Fee">&#8377;{{ $fee['fees'] ?? "" }} <span class="fee-tag-waived">Late Waived</span></td>
                                        @else
                                        <td class="col-fees highlight-2 num-col" data-label="Total Fee">&#8377;{{ $fee['fees'] ?? "" }}</td>
                                        @endif
                                        <td class="col-due highlight-4 center-col" data-label="Due Date">{{ $fee['due_date'] ?? '' }}</td>
                                        <td class="col-paid highlight-3 num-col" data-label="Paid">&#8377;{{ $fee['allocatedAmount'] ?? '0' }}</td>
                                        <td class="col-remaining highlight-1 num-col" data-label="Payable">&#8377;{{ $fee['remaining_amount'] ?? $fee['fees'] }}</td>
                                    </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Separate Table for BUS FEES -->
                @php
                    $busFees = collect($fee_final_data)->firstWhere('account_name', 'BUS FEES');
                    $hasBusFees = $busFees && ($busFees['remaining_amount'] ?? $busFees['fees']) > 0;
                @endphp

                @if($hasBusFees)
                    @php
                        $totalBusFees = $busFees['fees']; // Total bus fee
                        $remainingAmount = $busFees['remaining_amount'] ?? $totalBusFees; // Jo abhi tak bachi hai
                        $paidAmount = $totalBusFees - $remainingAmount; // Jo pay ho chuki hai

                        // Discount ke baad ka final amount calculate karein
                        $discount = $busFees['percentage'] ?? 0;
                        $totalBusFeesAfterDiscount = $totalBusFees - (($totalBusFees * $discount) / 100);
                        $remainingAmountAfterDiscount = $busFees['remaining_amount'] ?? $totalBusFeesAfterDiscount;
                        $paidAmountAfterDiscount = $totalBusFeesAfterDiscount - $remainingAmountAfterDiscount;

                        // Divide fees into 3 equal installments
                        $installmentAmount = round($totalBusFeesAfterDiscount / 3, 2);
                        $installments = [$installmentAmount, $installmentAmount, $installmentAmount];

                        // Remove paid installments dynamically
                        $remainingInstallments = [];
                        foreach ($installments as $installment) {
                            if ($paidAmountAfterDiscount >= $installment) {
                                $paidAmountAfterDiscount -= $installment;
                            } else {
                                $remainingInstallments[] = $installment;
                            }
                        }
                    @endphp
                    <div class="table-card">
                        <div class="table-card-header">
                            <span class="table-card-title"><i class="fa fa-bus" style="color: #0369a1;"></i> Bus Fees</span>
                            <span class="table-card-hint">Installment breakdown</span>
                        </div>
                        <div class="table-responsive">
                            <table class="ledger-table">
                                <colgroup>
                                    <col class="col-w-select">
                                    <col class="col-w-account">
                                    <col class="col-w-term">
                                    <col class="col-w-fees">
                                    <col class="col-w-due">
                                    <col class="col-w-paid">
                                    <col class="col-w-remaining">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th class="center-col">Select</th>
                                        <th>Account Name</th>
                                        <th class="center-col">Term</th>
                                        <th class="num-col">Fees</th>
                                        <th class="highlight-4 center-col">Due Date</th>
                                        <th class="highlight-3 num-col">Paid</th>
                                        <th class="highlight-1 num-col">Remaining</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($remainingInstallments as $index => $installment)
                                        <tr>
                                            <td class="col-select center-col">
                                                <input type="checkbox" class="fee-checkbox"
                                                    data-term="1st"
                                                    data-account-name="BUS FEES"
                                                    data-allocated-amount="{{ $busFees['allocatedAmount'] ?? 0 }}"
                                                    data-remaining-amount="{{ $installment }}"
                                                    data-late-fee="{{ $busFees['late_fee'] ?? 0 }}"
                                                    data-discount="{{ $busFees['percentage'] ?? 0 }}"
                                                    value="{{ $installment }}">
                                            </td>
                                            <td class="col-account" style="font-weight: 600;">BUS FEES</td>
                                            <td class="col-term center-col"><span class="term-chip">Term</span></td>
                                            <td class="col-fees highlight-2 num-col" data-label="Installment">&#8377;{{ $installment }}</td>
                                            <td class="col-due highlight-4 center-col" data-label="Due Date">{{ $busFees['due_date'] ?? '' }}</td>
                                            <td class="col-paid highlight-3 num-col" data-label="Paid">&#8377;{{ $busFees['allocatedAmount'] ?? '0' }}</td>
                                            <td class="col-remaining highlight-1 num-col" data-label="Payable">&#8377;{{ $installment }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <div class="mobile-secure-footer">
                    <i class="fa fa-shield-alt" style="color: #059669;"></i> 256-bit SSL Encrypted &middot; Razorpay Secure
                </div>

                <!-- Total & Sticky Checkout Dock -->
                <div class="checkout-card">
                    <h3 class="remaining_cls">
                        <span class="total-label">Total Payable</span>
                        <span class="total-amount-display">&#8377;<span id="totalAmount">0</span></span>
                    </h3>
                    <div class="checkout-actions">
                        <span class="secure-note"><i class="fa fa-shield-alt" style="color: #059669;"></i> Razorpay Secure Checkout</span>
                        <button id="submitFeesButton">
                            <i class="fa fa-lock"></i> Pay Now
                        </button>
                    </div>
                </div>

                <input type="hidden" id="studentId" value="{{ $student->id }}">
                <input type="hidden" id="lumsum" value="{{ $lum_checked }}" />
                <input type="hidden" id="dbConn" value="{{ $activeConn ?? '' }}">
            @endif
        @endif
    </section>
    <!-- JavaScript to calculate total -->
    <script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
         $(document).ready(function() {
            $('.fee-checkbox').change(function() {
                let total = 0;
                $('.fee-checkbox:checked').each(function() {
                    total += parseFloat($(this).val());
                });
                $('#totalAmount').text(total.toFixed(2)); // Update total
            });
            checkTotal();
        });
        function checkTotal(){
                let total = 0;
                $('.fee-checkbox:checked').each(function() {
                    total += parseFloat($(this).val());
                });
                $('#totalAmount').text(total.toFixed(2)); // Update total
            }
    </script>



    <script>
        function createRazorpayInstance(amount, transaction_id, order_id, key) {
                if(amount<=0){
                    alert("Please select Term/Fee");
                    return;
                }
                var scholar_id = jQuery("#scholar_id").val();
                return new Razorpay({
                    key: key, 
                    amount: Math.round(amount * 100), // Amount in paise
                    currency: 'INR',
                    name: 'LVN School',
                    order_id: order_id,
                    notes: {
                        "scholar_no": scholar_id,
                        "transaction_id": transaction_id
                    },
					method: {
						netbanking: false,
						card: false,
						wallet: false,
						upi: true
					},
                    prefill: {
                        name: 'Parent'
                        , email: ''
                    }
                    , handler: function(response) {
                        console.log(response);
                        $.ajax({
                            url: "{{ route('payment.success') }}",
                            type: "POST",
                            data: {
                                _token: '{{ csrf_token() }}',
                                razorpay_payment_id: response.razorpay_payment_id,
                                razorpay_order_id: response.razorpay_order_id,
                                razorpay_signature: response.razorpay_signature,
                                transaction_id: transaction_id // Pass the unique transaction ID
                            },
                            success: function (response) {
                                alert(response.message);
                                // Redirect to a success page or update the UI
                                window.location.href = '/thank-you?txn_id='+transaction_id;
                            },
                            error: function (xhr) {
                                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Payment verification failed!';
                                alert(msg);
                            }
                        });
                    }
                });
            }

        $(document).ready(function() {
            $('#submitFeesButton').click(function() {
                let selectedFees = {}; // To store the selected fees
                let studentId = $('#studentId').val(); // Assuming you have an input for student ID
                let total_fee = 0;
                let final_amount = document.getElementById("totalAmount").textContent;
                let lumsum =  $('#lumsum').val();
                // Loop through checked checkboxes and build the selected fees array
                var atLeastOneIsChecked = $('.fee-checkbox').eq(0).is(':checked');
                if(!atLeastOneIsChecked){
                    alert("Please select "+$('.fee-checkbox').eq(0).data("account-name")+" "+$('.fee-checkbox').eq(0).data("term"));
                    return;
                }
                
                $('.fee-checkbox:checked').each(function() {
                    let feeTerm = $(this).data('term');
                    let key = feeTerm + "_" + $(this).data('account-name');
					let accountName = $(this).data('account-name');
					let amount = parseFloat($(this).val());

					if (accountName === "BUS FEES") {
						if (selectedFees[key]) {
							// Add if BUS FEES already exists
							selectedFees[key].fees += amount;
							selectedFees[key].allocatedAmount += parseFloat($(this).data('allocated-amount')) || 0;
							selectedFees[key].remaining_amount += parseFloat($(this).data('remaining-amount')) || 0;
							selectedFees[key].discount += parseFloat($(this).data('discount')) || 0;
							selectedFees[key].late_fee += parseFloat($(this).data('late-fee')) || 0;
						} else {
							// Create if BUS FEES does not exist yet
							selectedFees[key] = {
								account_name: accountName,
								fee_term: feeTerm,
								fees: amount,
								allocatedAmount: parseFloat($(this).data('allocated-amount')) || 0,
								remaining_amount: parseFloat($(this).data('remaining-amount')) || 0,
								discount: parseFloat($(this).data('discount')) || 0,
								late_fee: parseFloat($(this).data('late-fee')) || 0
							};
						}
					} else {
						// For all other accounts → override
						selectedFees[key] = {
							account_name: accountName,
							fee_term: feeTerm,
							fees: amount,
							allocatedAmount: parseFloat($(this).data('allocated-amount')) || 0,
							remaining_amount: parseFloat($(this).data('remaining-amount')) || 0,
							discount: parseFloat($(this).data('discount')) || 0,
							late_fee: parseFloat($(this).data('late-fee')) || 0
						};
					}

                    total_fee += parseFloat($(this).val());
                });
                if(final_amount!=total_fee){
                    alert("Some error");
                    return;
                }
                // Send the data to the server via AJAX
                $.ajax({
                    url: "{{ route('store-fees-before-payment') }}", // Laravel route to handle the storing of fees
                    type: "POST",
                    data: {
                        _token: '{{ csrf_token() }}', // CSRF token
                        student_id: studentId,
                        db_conn: $('#dbConn').val(),
                        fees: selectedFees,
                        lumsum: lumsum
                    },
                    success: function(response) {
                        // Optionally redirect to the payment gateway
                        rzp = createRazorpayInstance(final_amount, response.transaction_id, response.order_id, response.key);
                        if (rzp) {
                            rzp.open();
                        }
                    },
                    error: function(response) {
                        var msg = (response.responseJSON && response.responseJSON.message) ? response.responseJSON.message : 'An error occurred while creating order.';
                        alert('Error: ' + msg);
                    }
                });
            });
        });

    </script>
</body>
</html>
