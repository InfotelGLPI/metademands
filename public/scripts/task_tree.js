/**
 * -------------------------------------------------------------------------
 * metademands plugin for GLPI
 * Copyright (C) 2018-2026 by the metademands Development Team.
 *
 * https://github.com/InfotelGLPI/metademands
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of metademands.
 *
 * metademands is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * metademands is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with metademands. If not, see <http://www.gnu.org/licenses/>.
 * --------------------------------------------------------------------------
 */

/**
 * "Tree" tab of a metademand (templates/task_tree.html.twig, TaskTree::showForMetademand()),
 * read only: the graph of what its ticket launches, drawn with Cytoscape.js, the library of the
 * impact analysis of GLPI (public/lib/cytoscape.js, with its dagre layout). A click on a child
 * shows its panel, rendered by the server.
 *
 * The tab is loaded through ajax: the trees are started when they come into the page, once
 * visible, Cytoscape.js measuring its container.
 */

/** Width of a node, and of the text in it, in pixels. */
const NODE_WIDTH = 230;
const TEXT_WIDTH = 210;

/** Characters of a line of a node, at its font size, to size its height. */
const LINE_LENGTH = 32;

/**
 * Height of the graph, in pixels: the one of the tree at its size, within these bounds. Shown
 * at most at its size, and never smaller than MIN_ZOOM: a larger tree is moved by dragging it.
 */
const MIN_HEIGHT = 360;
const MAX_HEIGHT = 1200;
const MIN_ZOOM = 0.75;
const PADDING = 20;

/** @type {Promise<void>|null} */
let library = null;

/**
 * Load the library of the core once in the page, unless the impact analysis already did.
 *
 * @param {string} url
 * @returns {Promise<void>}
 */
function loadLibrary(url) {
    if (window.cytoscape !== undefined) {
        return Promise.resolve();
    }
    if (library === null) {
        library = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = url;
            // Content Security Policy of GLPI: a script added by a script needs the nonce of the page
            const nonce = window.CFG_GLPI?.csp_nonce ?? document.querySelector('script[nonce]')?.nonce;
            if (nonce) {
                script.nonce = nonce;
            }
            script.addEventListener('load', () => resolve());
            script.addEventListener('error', () => {
                library = null;
                reject(new Error('Cytoscape.js could not be loaded'));
            });
            document.head.append(script);
        });
    }

    return library;
}

/**
 * Resolved once the element has a size: a tab not shown yet has none.
 *
 * @param {HTMLElement} element
 * @returns {Promise<void>}
 */
function whenVisible(element) {
    return new Promise((resolve) => {
        if (element.offsetWidth > 0 && element.offsetHeight > 0) {
            resolve();
            return;
        }
        const observer = new ResizeObserver(() => {
            if (element.offsetWidth > 0 && element.offsetHeight > 0) {
                observer.disconnect();
                resolve();
            }
        });
        observer.observe(element);
    });
}

/**
 * Height of a node after the lines of its label, long ones wrapping.
 *
 * @param {string} label
 * @returns {number}
 */
function nodeHeight(label) {
    const lines = label.split('\n')
        .reduce((count, line) => count + Math.max(1, Math.ceil(line.length / LINE_LENGTH)), 0);

    return 22 + lines * 16;
}

/**
 * Colours of the theme, as Cytoscape.js reads them: the -lt variants of Tabler are color-mix()
 * expressions, the -rgb ones its components.
 *
 * @param {HTMLElement} root
 * @returns {(name: string) => string}
 */
function themeColor(root) {
    const style = getComputedStyle(root);

    return (name) => `rgb(${style.getPropertyValue(`--tblr-${name}-rgb`).trim() || '128, 128, 128'})`;
}

/**
 * @param {HTMLElement} root
 * @param {Object} config see templates/task_tree.html.twig
 * @returns {Array<Object>}
 */
function getStyle(root, config) {
    const color = themeColor(root);
    const text = getComputedStyle(root).color;

    // The last rule matching an element wins: the kinds, then the validation, then the selection
    return [
        {
            selector: 'node',
            style: {
                shape: 'round-rectangle',
                width: NODE_WIDTH,
                height: 'data(height)',
                label: 'data(label)',
                'text-wrap': 'wrap',
                'text-max-width': TEXT_WIDTH,
                'text-valign': 'center',
                'text-halign': 'center',
                'font-size': 12,
                color: text,
                'border-width': 2,
            },
        },
        // One colour per kind of child, as the badges of the legend: a light background (the
        // alpha of a colour is ignored, the opacity is a property of its own)
        ...Object.entries(config.colors).map(([kind, name]) => ({
            selector: `node[kind = "${kind}"]`,
            style: {
                'background-color': color(name),
                'background-opacity': 0.14,
                'border-color': color(name),
            },
        })),
        {
            selector: 'node[?validation]',
            style: {
                'border-width': 4,
                'border-style': 'double',
                'border-color': color('orange'),
            },
        },
        {
            selector: 'node:selected',
            style: {
                'overlay-color': color('primary'),
                'overlay-opacity': 0.15,
                'overlay-padding': 6,
            },
        },
        // The conditions are written on the children: the links only tell them apart
        {
            selector: 'edge',
            style: {
                width: 2,
                'curve-style': 'taxi',
                'taxi-direction': 'rightward',
                'target-arrow-shape': 'triangle',
                'line-color': color('secondary'),
                'target-arrow-color': color('secondary'),
                'line-opacity': 0.8,
            },
        },
        {
            selector: 'edge[kind = "condition"]',
            style: {
                'line-color': color('purple'),
                'target-arrow-color': color('purple'),
            },
        },
        {
            selector: 'edge[kind = "after"]',
            style: {
                'line-style': 'dashed',
            },
        },
    ];
}

/**
 * Show the panel of a node, or the invitation to click one.
 *
 * @param {HTMLElement} root
 * @param {string|null} id
 */
function showPanel(root, id) {
    root.querySelectorAll('[data-md-task-tree-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.mdTaskTreePanel !== id;
    });
    root.querySelector('[data-md-task-tree-empty]').hidden = id !== null;
}

/**
 * Hierarchical layout of the core (dagre), from the metademand on the left to its children on
 * the right, one under the other: a metademand often launches many children, side by side they
 * made a line too wide to be read. Breadthfirst when dagre is missing.
 *
 * @param {Object} cy
 */
function runLayout(cy) {
    try {
        cy.layout({name: 'dagre', rankDir: 'LR', nodeSep: 18, rankSep: 80, edgeSep: 10, fit: false}).run();
    } catch {
        cy.layout({name: 'breadthfirst', directed: true, roots: cy.nodes().first(), fit: false}).run();
    }
}

/**
 * Show the whole tree at its size: the graph takes the height of the tree, within its bounds;
 * a tree too large for them is shown at MIN_ZOOM from its top left corner, to be dragged.
 *
 * @param {Object} cy
 * @param {HTMLElement} root element carrying data-md-task-tree
 */
function showWhole(cy, root) {
    const box = cy.elements().boundingBox();
    const height = `${Math.min(MAX_HEIGHT, Math.max(MIN_HEIGHT, box.h + 2 * PADDING))}px`;
    root.querySelector('[data-md-task-tree-canvas]').style.height = height;
    // The panel beside it scrolls within the same height
    root.querySelector('.md-task-tree-panel').style.maxHeight = height;
    cy.resize();
    cy.fit(undefined, PADDING);
    if (cy.zoom() > 1) {
        cy.zoom(1);
        cy.center();
    } else if (cy.zoom() < MIN_ZOOM) {
        cy.zoom(MIN_ZOOM);
        cy.pan({x: PADDING - box.x1 * MIN_ZOOM, y: PADDING - box.y1 * MIN_ZOOM});
    }
}

/**
 * @param {HTMLElement} root element carrying data-md-task-tree
 */
async function initTree(root) {
    if (root.dataset.mdTaskTreeInit) {
        return;
    }
    root.dataset.mdTaskTreeInit = '1';

    const config = JSON.parse(root.dataset.mdTaskTree);
    const canvas = root.querySelector('[data-md-task-tree-canvas]');
    try {
        await loadLibrary(config.library);
    } catch {
        root.querySelector('[data-md-task-tree-error]').hidden = false;
        return;
    }
    await whenVisible(canvas);

    const cy = window.cytoscape({
        container: canvas,
        elements: [
            ...config.elements.nodes.map((node) => ({
                group: 'nodes',
                data: {...node, height: nodeHeight(node.label)},
            })),
            ...config.elements.edges.map((edge) => ({group: 'edges', data: edge})),
        ],
        style: getStyle(root, config),
        // Read only: the graph is dragged and zoomed, its nodes stay where the layout put them
        autoungrabify: true,
        boxSelectionEnabled: false,
        // Zoomed by its buttons: the wheel scrolls the page, as anywhere else in GLPI
        userZoomingEnabled: false,
        minZoom: 0.2,
        maxZoom: 2.5,
    });
    runLayout(cy);
    showWhole(cy, root);

    cy.on('tap', 'node', (event) => showPanel(root, event.target.id()));
    cy.on('tap', (event) => {
        if (event.target === cy) {
            showPanel(root, null);
        }
    });

    root.querySelectorAll('[data-md-task-tree-zoom]').forEach((button) => {
        button.addEventListener('click', () => {
            const center = {x: canvas.clientWidth / 2, y: canvas.clientHeight / 2};
            switch (button.dataset.mdTaskTreeZoom) {
                case 'in':
                    cy.zoom({level: cy.zoom() * 1.25, renderedPosition: center});
                    break;
                case 'out':
                    cy.zoom({level: cy.zoom() / 1.25, renderedPosition: center});
                    break;
                default:
                    showWhole(cy, root);
            }
        });
    });

    new ResizeObserver(() => cy.resize()).observe(canvas);
}

/**
 * @param {ParentNode} parent
 */
function initTrees(parent) {
    parent.querySelectorAll('[data-md-task-tree]').forEach((root) => initTree(root));
}

initTrees(document);
new MutationObserver((mutations) => {
    mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
            if (node instanceof HTMLElement) {
                if (node.matches('[data-md-task-tree]')) {
                    initTree(node);
                }
                initTrees(node);
            }
        });
    });
}).observe(document.body, {childList: true, subtree: true});
