import { test } from 'node:test';
import assert from 'node:assert/strict';
import { clampPan, swipeAction, wrapIndex } from '../../resources/js/public/media-viewer.js';

test('navigation wraps in both directions', () => {
    assert.equal(wrapIndex(-1, 4), 3);
    assert.equal(wrapIndex(4, 4), 0);
    assert.equal(wrapIndex(7, 4), 3);
    assert.equal(wrapIndex(0, 0), 0);
});

test('panning a zoomed image never reveals the frame behind it', () => {
    assert.equal(clampPan(500, 1600, 800), 400);
    assert.equal(clampPan(-500, 1600, 800), -400);
    assert.equal(clampPan(120, 1600, 800), 120);
    assert.equal(clampPan(50, 600, 800), 0, 'smaller than the frame: no pan');
});

test('touch gestures: horizontal swipes navigate, a downward swipe closes', () => {
    assert.equal(swipeAction(-120, 10), 'next');
    assert.equal(swipeAction(120, -20), 'prev');
    assert.equal(swipeAction(10, 140), 'close');
    assert.equal(swipeAction(20, 30), null);
    assert.equal(swipeAction(-60, -90), null, 'upward swipes do nothing');
});
