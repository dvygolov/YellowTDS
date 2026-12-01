function createStatsTable(selector, columns, data) {
    return new Tabulator(selector, {
        layout: "fitData",
        columns: columns,
        nestedFieldSeparator: false,
        columnCalcs: "both",
        pagination: "local",
        paginationSize: 500,
        paginationSizeSelector: [25, 50, 100, 200, 500, 1000, 2000, 5000],
        paginationCounter: "rows",
        dataTree: true,
        dataTreeBranchElement: false,
        dataTreeStartExpanded: false,
        dataTreeChildIndent: 15,
        data: data,
        columnDefaults: {
            tooltip: true,
        },
        dependencies: {
            XLSX: XLSX,
        }
    });
}

function downloadStatsTableXlsx(table, treeData, fileBaseName) {
    const cols = table.getColumns().filter(c => c.isVisible() && c.getField());
    const fields = cols.map(c => c.getField());
    const titles = cols.map(c => c.getDefinition().title || c.getField());

    // Flatten the tree into rows with depth info.
    const rowDepths = [];
    const flatRows = [];
    function walkTree(nodes, depth) {
        for (const node of nodes) {
            flatRows.push(node);
            rowDepths.push(depth);
            if (node._children && node._children.length) {
                walkTree(node._children, depth + 1);
            }
        }
    }
    walkTree(treeData, 0);

    // TOTAL row from Tabulator's columnCalcs (correct formulas for %, ratios, etc.)
    const calcResults = table.getCalcResults();
    const totalData = calcResults.bottom || {};
    if (fields.length > 0) {
        totalData[fields[0]] = 'TOTAL';
    }

    const aoa = [titles];
    flatRows.forEach(node => {
        aoa.push(fields.map(f => {
            const v = node[f];
            return v !== undefined && v !== null ? v : '';
        }));
    });
    aoa.push(fields.map(f => {
        const v = totalData[f];
        if (v === undefined || v === null) return '';
        if (typeof v === 'string' && v !== 'TOTAL') {
            const n = parseFloat(v);
            if (!isNaN(n)) return n;
        }
        return v;
    }));

    const ws = XLSX.utils.aoa_to_sheet(aoa);
    // SheetJS community writes hidden rows but not outlineLevel.
    ws['!rows'] = [{}];
    rowDepths.forEach(d => ws['!rows'].push(d > 0 ? { hidden: true } : {}));
    ws['!rows'].push({});

    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Sheet1');

    const fileName = fileBaseName + getDateSuffix() + '.xlsx';
    const maxDepth = Math.max(0, ...rowDepths);
    if (maxDepth > 0) {
        const zipData = XLSX.write(wb, { bookType: 'xlsx', type: 'array', compression: true });
        const zip = new JSZip();
        zip.loadAsync(zipData).then(z => {
            return z.file('xl/worksheets/sheet1.xml').async('string');
        }).then(xml => {
            let rowIdx = 0;
            xml = xml.replace(/<row /g, (match) => {
                const dataIdx = rowIdx - 1;
                rowIdx++;
                if (dataIdx >= 0 && dataIdx < rowDepths.length && rowDepths[dataIdx] > 0) {
                    return match + 'outlineLevel="' + rowDepths[dataIdx] + '" ';
                }
                return match;
            });
            xml = xml.replace(/<sheetPr[^>]*\/>/, '<sheetPr><outlinePr summaryBelow="0"/></sheetPr>');
            xml = xml.replace(/<sheetPr>/, '<sheetPr><outlinePr summaryBelow="0"/>');
            if (!xml.includes('outlinePr')) {
                xml = xml.replace(/<worksheet[^>]*>/, '$&<sheetPr><outlinePr summaryBelow="0"/></sheetPr>');
            }
            return zip.file('xl/worksheets/sheet1.xml', xml).generateAsync({
                type: 'blob',
                mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            });
        }).then(blob => {
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = fileName;
            a.click();
            URL.revokeObjectURL(url);
        });
    } else {
        XLSX.writeFile(wb, fileName);
    }
}
