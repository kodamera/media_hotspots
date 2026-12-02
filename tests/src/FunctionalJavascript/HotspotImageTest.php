<?php

declare(strict_types=1);

namespace Drupal\Tests\media_hotspots\FunctionalJavascript;

use Drupal\file\Entity\File;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests a hotspot image in a browser: panels, zoom, keyboard and the editor.
 *
 * @group media_hotspots
 */
#[Group('media_hotspots')]
#[RunTestsInSeparateProcesses]
class HotspotImageTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['media', 'media_hotspots'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The hotspot image under test.
   */
  protected MediaInterface $media;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('media.settings')->set('standalone_url', TRUE)->save();
    $this->container->get('router.builder')->rebuild();

    $user = $this->drupalCreateUser(['access content', 'view media', 'administer media']);

    // Large enough that one pixel is a fraction of a percent of it.
    $image = imagecreatetruecolor(800, 500);
    imagefill($image, 0, 0, imagecolorallocate($image, 200, 215, 225));
    imagepng($image, 'public://site-plan.png');
    $file = File::create(['uri' => 'public://site-plan.png', 'status' => 1, 'uid' => $user->id()]);
    $file->save();
    $this->media = Media::create([
      'bundle' => 'hotspot_image',
      'name' => 'Site plan',
      'status' => 1,
      'uid' => $user->id(),
      'field_media_hotspot_image' => ['target_id' => $file->id(), 'alt' => 'A site plan'],
      'field_hotspots' => [
        [
          'x' => 25,
          'y' => 40,
          'title' => 'Main entrance',
          'body' => 'Open 8 to 17.',
          'format' => 'plain_text',
          'url' => '/user',
        ],
        ['x' => 90, 'y' => 85, 'title' => 'Parking'],
      ],
    ]);
    $this->media->save();

    $this->drupalLogin($user);

  }

  /**
   * Runs a script in the page and returns its value.
   */
  protected function js(string $expression): mixed {
    return $this->getSession()->evaluateScript('(() => { ' . $expression . ' })()');
  }

  /**
   * Sends real key presses to the element that has focus.
   */
  protected function pressKeys(string $keys): void {
    $this->getSession()->getDriver()->getWebDriverSession()->element('css selector', ':focus')->postValue([
      'text' => $keys,
      'value' => preg_split('//u', $keys, -1, PREG_SPLIT_NO_EMPTY),
    ]);
  }

  /**
   * A pin opens its panel next to it, and Escape gives focus back.
   */
  public function testPanels(): void {
    $this->drupalGet($this->media->toUrl());
    $assert = $this->assertSession();
    $assert->elementExists('css', '[data-media-hotspots="interactive"]');
    $this->assertSame(0, $this->js('return document.querySelectorAll("[data-media-hotspots-panel]:popover-open").length;'));

    $this->getSession()->getPage()->find('css', 'button[data-media-hotspots-pin]')->click();
    // The script places the panel once the browser has opened it.
    $this->assertJsCondition('document.querySelector("[data-media-hotspots-panel]:popover-open.is-positioned") !== null');
    $this->assertTrue($this->js('return document.querySelector("[data-media-hotspots-panel]:popover-open").textContent.includes("Open 8 to 17.");'));
    // The panel is inside the screen.
    $this->assertTrue($this->js('const b = document.querySelector("[data-media-hotspots-panel]:popover-open").getBoundingClientRect(); return b.left >= 0 && b.top >= 0 && b.right <= innerWidth && b.bottom <= innerHeight;'));

    // Only one panel is open at a time.
    $this->js('document.querySelectorAll("button[data-media-hotspots-pin]")[1].click();');
    $this->assertSame(1, $this->js('return document.querySelectorAll("[data-media-hotspots-panel]:popover-open").length;'));
    $this->assertTrue($this->js('return document.querySelector("[data-media-hotspots-panel]:popover-open").textContent.includes("Parking");'));

    $this->js('document.querySelectorAll("button[data-media-hotspots-pin]")[1].focus();');
    $this->pressKeys("\u{E00C}");
    $this->assertSame(0, $this->js('return document.querySelectorAll("[data-media-hotspots-panel]:popover-open").length;'));
    $this->assertTrue($this->js('return document.activeElement === document.querySelectorAll("button[data-media-hotspots-pin]")[1];'));
  }

  /**
   * The same image twice on a page: each pin opens its own copy's panel.
   *
   * Render cache repeats the ids, which the script then makes unique.
   */
  public function testSameImageTwice(): void {
    $this->drupalGet($this->media->toUrl());
    // What a second, cached copy of the same media looks like.
    $this->js('const root = document.querySelector("[data-media-hotspots]"); const copy = document.createElement("div"); copy.innerHTML = root.outerHTML.replace(/ data-once="[^"]*"/g, "").replace(/--[a-z0-9]{6}(?=["-])/g, ""); document.body.append(copy); const before = copy.querySelector("[data-media-hotspots-panel]").id; Drupal.attachBehaviors(copy); window.copyRoot = copy; window.idBefore = before;');

    $this->assertSame(4, $this->js('return document.querySelectorAll("[data-media-hotspots-panel]").length;'));
    $this->assertSame(4, $this->js('return new Set([...document.querySelectorAll("[data-media-hotspots-panel]")].map((p) => p.id)).size;'));

    // A pin in the copy opens the panel inside the copy, with a title that
    // still names it.
    $this->js('window.copyRoot.querySelector("button[data-media-hotspots-pin]").click();');
    $this->assertJsCondition('document.querySelector("[data-media-hotspots-panel]:popover-open.is-positioned") !== null');
    $this->assertTrue($this->js('const p = document.querySelector("[data-media-hotspots-panel]:popover-open"); return window.copyRoot.contains(p) && document.getElementById(p.getAttribute("aria-labelledby")).textContent.trim() === "Main entrance";'));
  }

  /**
   * Zoom buttons scale the image, arrow keys move it and Escape resets it.
   */
  public function testZoomAndKeyboard(): void {
    $this->drupalGet($this->media->toUrl());
    $transform = 'return document.querySelector("[data-media-hotspots-stage]").style.transform;';

    // The script shows the buttons, zoom out starts disabled.
    $this->assertFalse($this->js('return document.querySelector("[data-media-hotspots-controls]").hidden;'));
    $this->assertTrue($this->js('return document.querySelector("[data-media-hotspots-zoom=out]").disabled;'));

    $this->js('const b = document.querySelector("[data-media-hotspots-zoom=in]"); b.focus(); b.click();');
    $this->assertStringContainsString('scale(2)', $this->js($transform));
    $this->assertTrue($this->js('return document.querySelector("[data-media-hotspots]").classList.contains("is-zoomed");'));
    $this->assertFalse($this->js('return document.querySelector("[data-media-hotspots-zoom=out]").disabled;'));
    // Pins keep their size: the stage hands them the inverse scale.
    $this->assertEquals(0.5, (float) $this->js('return document.querySelector("[data-media-hotspots-stage]").style.getPropertyValue("--media-hotspots-counter-scale");'));

    // Arrow keys move a zoomed image.
    $before = $this->js($transform);
    $this->pressKeys("\u{E014}");
    $this->assertNotSame($before, $this->js($transform));

    // A pin reached by keyboard is moved into view. Shift+Tab goes from the
    // zoom in button to zoom out, then to the last pin, which is outside the
    // visible part at this zoom.
    $this->js('const b = document.querySelector("[data-media-hotspots-zoom=in]"); b.click(); b.focus();');
    $this->pressKeys("\u{E008}\u{E004}\u{E000}");
    $this->pressKeys("\u{E008}\u{E004}\u{E000}");
    $this->assertTrue($this->js('const a = document.activeElement; if (!a.hasAttribute("data-media-hotspots-pin")) { return "focus on " + a.outerHTML.slice(0, 60); } const r = a.getBoundingClientRect(); const v = document.querySelector("[data-media-hotspots-viewport]").getBoundingClientRect(); const x = r.left + r.width / 2; const y = r.top + r.height / 2; return x > v.left && x < v.right && y > v.top && y < v.bottom;'));

    // At the largest zoom the button is disabled and focus moves on.
    $this->js('const b = document.querySelector("[data-media-hotspots-zoom=in]"); b.focus(); b.click();');
    $this->assertStringContainsString('scale(4)', $this->js($transform));
    $this->assertTrue($this->js('return document.querySelector("[data-media-hotspots-zoom=in]").disabled;'));
    $this->assertSame('out', $this->js('return document.activeElement.getAttribute("data-media-hotspots-zoom");'));

    // Escape resets the zoom.
    $this->pressKeys("\u{E00C}");
    $this->assertSame('', $this->js($transform));
    $this->assertFalse($this->js('return document.querySelector("[data-media-hotspots]").classList.contains("is-zoomed");'));
  }

  /**
   * The visual editor adds, moves and saves hotspots.
   */
  public function testEditor(): void {
    $this->drupalGet($this->media->toUrl('edit-form'));
    $assert = $this->assertSession();
    $page = $this->getSession()->getPage();
    $assert->waitForElement('css', '.media-hotspots-editor button.media-hotspots__pin');
    $this->assertSame(2, $this->js('return document.querySelectorAll(".media-hotspots-editor button.media-hotspots__pin").length;'));

    // The position numbers are tucked away, closed.
    $this->assertFalse($this->js('return document.querySelector(".js-media-hotspot-item details").open;'));

    // Selecting a pin opens its fields; an arrow key moves it.
    $page->find('css', '.media-hotspots-editor button.media-hotspots__pin')->click();
    $this->assertSame('25', $this->js('return document.querySelector(".js-media-hotspot-item[open] .js-media-hotspot-x").value;'));
    $this->pressKeys("\u{E014}");
    $this->assertGreaterThan(25, (float) $this->js('return document.querySelector(".js-media-hotspot-item[open] .js-media-hotspot-x").value;'));

    // Typing a number moves the pin on the image.
    $this->js('const f = document.querySelector(".js-media-hotspot-item[open] .js-media-hotspot-x"); f.value = "60"; f.dispatchEvent(new Event("input", { bubbles: true }));');
    $this->assertStringContainsString('--media-hotspots-x: 60%', $this->js('return document.querySelector(".media-hotspots-editor button.media-hotspots__pin").getAttribute("style");'));

    // Clicking the image adds a hotspot there.
    $this->js('const i = document.querySelector(".media-hotspots-editor .media-hotspots__stage img"); const b = i.getBoundingClientRect(); i.dispatchEvent(new MouseEvent("click", { bubbles: true, clientX: b.left + b.width * 0.5, clientY: b.top + b.height * 0.1 }));');
    $assert->waitForElement('css', '.js-media-hotspot-item[open] .js-media-hotspot-title');
    $this->assertSame(3, $this->js('return document.querySelectorAll(".media-hotspots-editor button.media-hotspots__pin").length;'));
    $this->js('const t = document.querySelector(".js-media-hotspot-item[open] .js-media-hotspot-title"); t.value = "Cafe"; t.dispatchEvent(new Event("input", { bubbles: true }));');

    $page->pressButton('Save');
    // Waits out the page load instead of reading a page that is going away.
    $this->assertNotNull($assert->waitForText('has been updated'));

    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache();
    $pins = $storage->load($this->media->id())->get('field_hotspots');
    $this->assertCount(3, $pins);
    $this->assertEquals(60, $pins[0]->x);
    $this->assertSame('Cafe', $pins[2]->title);
    $this->assertEqualsWithDelta(50, $pins[2]->x, 1);
    $this->assertEqualsWithDelta(10, $pins[2]->y, 1);
  }

}
