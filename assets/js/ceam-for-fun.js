/* CEAM For Fun pages (0.71.0, branded cards 0.73.0).
   Games and generators in the visitor's browser only:
   no account, no sound, nothing sent to or stored by
   the site. Carnival Bingo alone keeps its card and
   taps in this browser's local storage, said on the
   page, with a clear reset. The pure logic at the top
   takes its random source as an argument, so a Node
   harness can prove the same code the page runs. */
(function () {
  "use strict";

  var BUDGETS = [
    "Under \u00A320, charity shops and cardboard",
    "Under \u00A350, one hero piece and clever scraps",
    "Under \u00A3100, foam, fabric and patience",
    "The big build, saved for and planned properly",
    "Nothing new at all, only what is already in the house"
  ];
  var TWISTS = [
    "Add one thing that lights up",
    "Make it parade proof in the rain",
    "Include a pocket big enough for a water bottle",
    "Build it so you can sit down in it",
    "Add a prop you can hand to a child for a photo",
    "Use one charity shop find, unaltered",
    "Make the helmet come off in five seconds",
    "Add a secret snack compartment",
    "Finish it a week early, for once",
    "Make it spotter friendly, with nothing trailing",
    "Add one detail only true fans will notice",
    "Build it with a friend, as a pair"
  ];
  var QUIZ_TYPES = {
    hero: { name: "The Parade Hero", text: "Front of the parade, waving until your arm aches, first into every photo and last to take the helmet off. Children spot you a street away." },
    maker: { name: "The Workshop Wizard", text: "Happiest with foam, glue and a plan. Your costume has a spreadsheet, your repairs kit has saved three other people, and you finished a week early." },
    spotter: { name: "The Unsung Hero", text: "Water, shade, gaps in the costume and a calm word at the right moment. The parade works because you are watching it. Spotters make the day possible." },
    dino: { name: "The Dinosaur Diplomat", text: "Eccentric, unhurried and impossible to miss. You believe in top hats, good manners and taking the long way round so everybody gets a photo." }
  };
  var QUIZ = [
    { q: "It is parade morning. Where are you?", a: [
      ["Already in costume, posing", "hero"],
      ["Doing one last repair, calmly", "maker"],
      ["Checking everybody has water", "spotter"],
      ["Taking breakfast seriously, in a hat", "dino"] ] },
    { q: "Pick a parade essential.", a: [
      ["A prop children can hold", "hero"],
      ["Spare glue, tape and pins", "maker"],
      ["Water, sun cream and a phone", "spotter"],
      ["A monocle, obviously", "dino"] ] },
    { q: "The parade stops for five minutes. You:", a: [
      ["Work the crowd", "hero"],
      ["Inspect a loose strap", "maker"],
      ["Count your characters and hand out water", "spotter"],
      ["Bow to the nearest toddler", "dino"] ] },
    { q: "Your costume philosophy is:", a: [
      ["Bigger, brighter, seen from space", "hero"],
      ["Measure twice, glue once", "maker"],
      ["Comfortable shoes beat everything", "spotter"],
      ["Elegance first, speed never", "dino"] ] },
    { q: "It starts to rain. You:", a: [
      ["Pose harder", "hero"],
      ["Know exactly which parts are waterproof", "maker"],
      ["Find cover for the characters who need it", "spotter"],
      ["Declare it character building weather", "dino"] ] },
    { q: "Best part of the day?", a: [
      ["The cheer when the parade turns the corner", "hero"],
      ["Seeing the build out in the wild", "maker"],
      ["Everybody home safe, fed and smiling", "spotter"],
      ["A small child waving back", "dino"] ] }
  ];
  var BINGO_ITEMS = [
    "A trooper", "A dinosaur", "Spotter with water", "A top hat",
    "A cape in the wind", "A child waving", "A lightsaber", "A shield",
    "Matching pair", "A big helmet", "Someone posing", "A spotter counting",
    "A princess", "A robot", "Face paint", "A flag",
    "Ice cream", "A brass band", "Bunting", "A mascot",
    "Superhero landing", "A wand", "Bubbles", "A group photo",
    "A spotter with sun cream", "Reggie himself", "A monocle", "Confetti"
  ];
  var SAYINGS = [
    ["Cosplay tip", "A costume is finished when you can sit down, stand up and find your water without assistance. Everything before that is sculpture."],
    ["Cosplay tip", "Measure twice, cut once, and keep the offcuts. The offcuts are next year's repairs."],
    ["Cosplay tip", "Comfortable shoes are not a compromise. They are the difference between a parade and an ordeal."],
    ["Cosplay tip", "If the helmet cannot come off in five seconds, it is not a helmet. It is a commitment."],
    ["Cosplay tip", "Test the costume on stairs before the event. Stairs have ended more heroes than villains."],
    ["Cosplay tip", "A pocket for water is worth ten decorative buckles. I say this as a gentleman of considerable buckle."],
    ["Carnival advice", "Thank your spotter. Then thank them again, because the first time you were dehydrated."],
    ["Carnival advice", "Wave back. Every time. Somewhere in that crowd is a child who will remember it for years."],
    ["Carnival advice", "Arrive early, dress slowly, and never trust a forecast that says fine all day."],
    ["Carnival advice", "Drink before you are thirsty. A dinosaur of my size learns this exactly once."],
    ["Carnival advice", "The parade is not a race. The long way round is where the photographs are."],
    ["Carnival advice", "If a child is shy, kneel, wait, and let them decide. Good manners scale to any height."],
    ["Dinosaur wisdom", "Extinction is no excuse for poor tailoring."],
    ["Dinosaur wisdom", "One should always wear the hat. The occasion will rise to meet it."],
    ["Dinosaur wisdom", "I have waited sixty six million years for a carnival. I can wait five minutes for a photograph."],
    ["Dinosaur wisdom", "A monocle is not about seeing better. It is about being seen correctly."],
    ["Dinosaur wisdom", "Create, inspire, unite. In that order, and preferably before lunch."],
    ["Dinosaur wisdom", "Being four metres long teaches patience, turning circles, and the value of friends who watch the gaps."]
  ];
  var NAME_PARTS = {
    titles: ["Captain", "Doctor", "Professor", "Sir", "Lady", "Major", "Agent", "Commander", "The Amazing", "Baron"],
    first: ["Velvet", "Thunder", "Copper", "Moonlight", "Bramble", "Starling", "Ember", "Harbour", "Juniper", "Tempest", "Marigold", "Onyx"],
    last: ["Clawsworth", "Brighthelm", "Stormcloak", "Puddleduck", "Nightingale", "Ironboot", "Seabreeze", "Thistledown", "Goldbuckle", "Raptor", "Carnival", "Worthing"],
    teams: ["The Seafront Sentinels", "The Bunting Brigade", "The Parade Guard", "The Foam and Glory Society", "The Spotter's Circle", "The Midnight Makers", "The Carnival Court", "The Bucket and Spade Battalion"],
    cries: ["By bunting and bravery!", "Water first, glory second!", "The parade waits for no one, except children!", "Glue guns at dawn!", "Create, inspire, unite!", "Mind the tail, please!", "For Worthing and comfortable shoes!", "Hats on, hearts open!"]
  };

  function pick(rng, list) {
    if (!list || !list.length) { return null; }
    var index = Math.floor(rng() * list.length);
    if (index < 0) { index = 0; }
    if (index >= list.length) { index = list.length - 1; }
    return list[index];
  }
  function shuffle(rng, list) {
    var out = list.slice(), i, j, held;
    for (i = out.length - 1; i > 0; i--) {
      j = Math.floor(rng() * (i + 1));
      if (j > i) { j = i; }
      held = out[i]; out[i] = out[j]; out[j] = held;
    }
    return out;
  }
  function challenge(rng, characters) {
    var character = pick(rng, characters);
    if (!character) { return null; }
    return {
      character: character.name,
      franchise: character.franchise || "",
      budget: pick(rng, BUDGETS),
      twist: pick(rng, TWISTS)
    };
  }
  function quizResult(answers) {
    var counts = {}, best = null, i, key;
    for (i = 0; i < answers.length; i++) {
      counts[answers[i]] = (counts[answers[i]] || 0) + 1;
    }
    /* A tie goes to the type answered last, so the result
       follows the person rather than array order. There
       is no score and no ranking to show. */
    for (i = 0; i < answers.length; i++) {
      key = answers[i];
      if (best === null || counts[key] >= counts[best]) { best = key; }
    }
    return best;
  }
  function bingoCard(rng) { return shuffle(rng, BINGO_ITEMS).slice(0, 16); }
  function bingoLines(taps) {
    var lines = [], i, row, col;
    for (i = 0; i < 4; i++) {
      row = [i * 4, i * 4 + 1, i * 4 + 2, i * 4 + 3];
      col = [i, i + 4, i + 8, i + 12];
      lines.push(row); lines.push(col);
    }
    lines.push([0, 5, 10, 15]); lines.push([3, 6, 9, 12]);
    return lines.filter(function (line) {
      return line.every(function (index) { return !!taps[index]; });
    }).length;
  }
  function validBingo(saved) {
    return !!saved && Array.isArray(saved.card) && saved.card.length === 16 &&
      saved.card.every(function (item) { return BINGO_ITEMS.indexOf(item) >= 0; }) &&
      new Set(saved.card).size === 16 &&
      Array.isArray(saved.taps) && saved.taps.length === 16;
  }
  function memoryDeck(rng, characters) {
    var pairs = Math.min(8, characters.length);
    if (pairs < 4) { return []; }
    var chosen = shuffle(rng, characters).slice(0, pairs), deck = [];
    chosen.forEach(function (character, index) {
      deck.push({ pair: index, name: character.name, image_url: character.image_url });
      deck.push({ pair: index, name: character.name, image_url: character.image_url });
    });
    return shuffle(rng, deck);
  }
  function isMatch(a, b) { return !!a && !!b && a !== b && a.pair === b.pair; }
  function generatedName(rng) {
    return {
      name: pick(rng, NAME_PARTS.titles) + " " + pick(rng, NAME_PARTS.first) + " " + pick(rng, NAME_PARTS.last),
      team: pick(rng, NAME_PARTS.teams),
      catchphrase: pick(rng, NAME_PARTS.cries)
    };
  }
  function saying(rng, avoid) {
    var chosen = pick(rng, SAYINGS), guard = 0;
    while (avoid && chosen[1] === avoid && guard < 20) { chosen = pick(rng, SAYINGS); guard++; }
    return { category: chosen[0], text: chosen[1] };
  }
  /* Days to a real event target. Null in, null out: a
     planned event has no target and can never gain one
     here. The target carries the site timezone offset,
     so a phone anywhere counts to the site's date. */
  function countdown(nowMs, targetMs, endMs) {
    if (targetMs === null || targetMs === undefined || isNaN(targetMs)) { return null; }
    if (nowMs >= targetMs) {
      return { state: endMs && nowMs < endMs ? "underway" : "today", days: 0 };
    }
    return { state: "coming", days: Math.ceil((targetMs - nowMs) / 86400000) };
  }
  function countdownLine(result) {
    if (!result) { return ""; }
    if (result.state === "underway") { return "Happening now"; }
    if (result.state === "today") { return "Today"; }
    return result.days === 1 ? "1 day to go" : result.days + " days to go";
  }

  /* Copied words always carry the website, once. */
  function brandCopy(text, brand) {
    var site = brand && brand.website ? String(brand.website) : "";
    text = String(text);
    if (!site || text.indexOf(site) >= 0) { return text; }
    return text + " " + site;
  }
  /* The selector default, clamped to the real list. */
  function countdownChoice(events, defaultIndex) {
    if (!events || !events.length) { return -1; }
    var index = Math.floor(Number(defaultIndex));
    if (isNaN(index) || index < 0) { return 0; }
    return Math.min(index, events.length - 1);
  }
  function eventCountdown(nowMs, event) {
    if (!event || !event.countdown_target) { return null; }
    return countdown(nowMs, Date.parse(event.countdown_target),
      event.countdown_end ? Date.parse(event.countdown_end) : null);
  }
  function cardFilename(title) {
    var slug = String(title || "event").toLowerCase()
      .replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 60);
    return "cosplay-allstars-" + (slug || "event") + "-countdown.png";
  }
  /* A logo fitted inside its plate area, never stretched. */
  function logoFit(width, height, maxWidth, maxHeight) {
    if (!width || !height) { return null; }
    var scale = Math.min(maxWidth / width, maxHeight / height);
    return { width: Math.round(width * scale), height: Math.round(height * scale) };
  }

  var logic = {
    BUDGETS: BUDGETS, TWISTS: TWISTS, QUIZ: QUIZ, QUIZ_TYPES: QUIZ_TYPES,
    BINGO_ITEMS: BINGO_ITEMS, SAYINGS: SAYINGS, NAME_PARTS: NAME_PARTS,
    pick: pick, shuffle: shuffle, challenge: challenge, quizResult: quizResult,
    bingoCard: bingoCard, bingoLines: bingoLines, validBingo: validBingo,
    memoryDeck: memoryDeck, isMatch: isMatch, generatedName: generatedName,
    saying: saying, countdown: countdown, countdownLine: countdownLine,
    brandCopy: brandCopy, countdownChoice: countdownChoice,
    eventCountdown: eventCountdown, cardFilename: cardFilename, logoFit: logoFit
  };
  if (typeof module !== "undefined" && module.exports) { module.exports = logic; }
  if (typeof document === "undefined") { return; }

  var dataNode = document.getElementById("ceam-ff-data");
  var app = document.getElementById("ceam-ff-app");
  if (!dataNode || !app) { return; }
  var data = {};
  try { data = JSON.parse(dataNode.textContent || "{}"); } catch (error) { data = {}; }
  var reduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var brand = data.brand || {};
  if (!brand.website) { brand.website = window.location.host; }
  if (!brand.motto) { brand.motto = "Create. Inspire. Unite."; }
  /* The real site logo, loaded once. Same origin needs
     no permission dance. A logo on another origin is
     asked for with CORS, so it either loads cleanly or
     not at all, and a canvas can never be tainted into
     refusing its download. Failure, slowness or no logo
     at all all fall back to clean words. */
  var logoImage = null, logoState = "none", logoWaiters = [];
  function logoSettled(state) {
    if (logoState !== "loading") { return; }
    logoState = state;
    logoWaiters.splice(0).forEach(function (waiter) { waiter(); });
  }
  function whenLogoReady(callback) {
    if (logoState === "loading") { logoWaiters.push(callback); } else { callback(); }
  }
  if (brand.logo_url) {
    logoState = "loading";
    logoImage = new Image();
    try {
      if (new URL(brand.logo_url, window.location.href).origin !== window.location.origin) {
        logoImage.crossOrigin = "anonymous";
      }
    } catch (error) { /* A relative address is same origin. */ }
    logoImage.onload = function () { logoSettled(logoImage.naturalWidth ? "ready" : "failed"); };
    logoImage.onerror = function () { logoSettled("failed"); };
    window.setTimeout(function () { logoSettled("failed"); }, 4000);
    logoImage.src = brand.logo_url;
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) { node.className = className; }
    if (text !== undefined) { node.textContent = text; }
    return node;
  }
  function button(label, className, onClick) {
    var node = el("button", className || "", label);
    node.type = "button";
    node.addEventListener("click", onClick);
    return node;
  }
  function panel(centre) {
    var node = el("section", "ceam-ff-panel" + (centre ? " ceam-ff-centre" : ""));
    app.appendChild(node);
    return node;
  }
  function statusLine(parent) {
    var node = el("p", "ceam-ff-status", "");
    node.setAttribute("aria-live", "polite");
    parent.appendChild(node);
    return node;
  }
  function copyText(text, status) {
    text = brandCopy(text, brand);
    function done() { status.textContent = "Copied. Paste it wherever you like."; }
    function failed() { status.textContent = "Copy did not work in this browser. The words are on the page to copy by hand."; }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, failed);
      return;
    }
    var area = document.createElement("textarea");
    area.value = text;
    area.setAttribute("readonly", "");
    area.style.position = "absolute";
    area.style.left = "-9999px";
    document.body.appendChild(area);
    area.select();
    try { document.execCommand("copy") ? done() : failed(); } catch (error) { failed(); }
    document.body.removeChild(area);
  }
  function download(canvas, filename) {
    /* Wait for the logo attempt, redraw with whatever
       arrived, then download. A failed logo is words
       alone, never a failed download. */
    whenLogoReady(function () {
      if (canvas._ceamCard) {
        drawCard(canvas, canvas._ceamCard[0], canvas._ceamCard[1], canvas._ceamCard[2], canvas._ceamCard[3]);
      }
      var link = document.createElement("a");
      link.download = filename;
      link.href = canvas.toDataURL("image/png");
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    });
  }

  var STYLES = {
    plum: { label: "Plum parade", top: "#4a2440", low: "#180a1e", accent: "#ffb020", ink: "#ffffff", soft: "#eccfe0" },
    seaside: { label: "Seaside", top: "#0e7490", low: "#082f3d", accent: "#facc15", ink: "#ffffff", soft: "#cffafe" },
    comic: { label: "Comic burst", top: "#e11d63", low: "#5e1030", accent: "#facc15", ink: "#ffffff", soft: "#ffe4ec" },
    midnight: { label: "Midnight", top: "#1d2a63", low: "#070b24", accent: "#7dd3fc", ink: "#ffffff", soft: "#c7d2fe" }
  };
  function wrap(ctx, text, maxWidth) {
    var words = String(text).split(/\s+/), lines = [], line = "";
    words.forEach(function (word) {
      var trial = line ? line + " " + word : word;
      if (ctx.measureText(trial).width > maxWidth && line) { lines.push(line); line = word; }
      else { line = trial; }
    });
    if (line) { lines.push(line); }
    return lines;
  }
  function star(ctx, x, y, radius, colour) {
    ctx.beginPath();
    for (var i = 0; i < 10; i++) {
      var r = i % 2 === 0 ? radius : radius * 0.46;
      var a = -Math.PI / 2 + i * Math.PI / 5;
      if (i === 0) { ctx.moveTo(x + r * Math.cos(a), y + r * Math.sin(a)); }
      else { ctx.lineTo(x + r * Math.cos(a), y + r * Math.sin(a)); }
    }
    ctx.closePath();
    ctx.fillStyle = colour;
    ctx.fill();
  }
  /* One share card, 1080 by 1080, original coded art
     with a cream brand plate at the foot of every card:
     the real site logo where it loaded, Cosplay
     Allstars, the website and the motto. The plate is
     pale on purpose, so a logo drawn for a website
     header stays readable on every style. */
  function drawCard(canvas, styleKey, kicker, heading, lines) {
    var style = STYLES[styleKey] || STYLES.plum;
    canvas._ceamCard = [styleKey, kicker, heading, lines];
    canvas.width = 1080; canvas.height = 1080;
    var ctx = canvas.getContext("2d");
    var gradient = ctx.createLinearGradient(0, 0, 0, 1080);
    gradient.addColorStop(0, style.top);
    gradient.addColorStop(1, style.low);
    ctx.fillStyle = gradient;
    ctx.fillRect(0, 0, 1080, 1080);
    var colours = ["#ff7078", "#ffb020", "#2dd4bf", "#7dd3fc", "#f472b6", "#facc15"], i, x, y;
    if (styleKey === "comic") {
      ctx.save();
      ctx.translate(540, 540);
      for (i = 0; i < 24; i++) {
        ctx.rotate(Math.PI / 12);
        ctx.fillStyle = i % 2 ? "rgba(255,255,255,.10)" : "rgba(0,0,0,.08)";
        ctx.beginPath(); ctx.moveTo(0, 0); ctx.lineTo(820, -70); ctx.lineTo(820, 70); ctx.closePath(); ctx.fill();
      }
      ctx.restore();
    }
    for (i = 0; i < 70; i++) {
      x = 24 + (i * 173) % 1032; y = 30 + (i * 97) % 1020;
      ctx.globalAlpha = 0.25 + (i % 4) * 0.14;
      if (i % 3 === 0) { star(ctx, x, y, 9 + (i % 3) * 4, colours[i % 6]); }
      else { ctx.fillStyle = colours[i % 6]; ctx.save(); ctx.translate(x, y); ctx.rotate((i * 37 % 110 - 55) * Math.PI / 180); ctx.fillRect(-11, -4, 22, 8); ctx.restore(); }
    }
    ctx.globalAlpha = 1;
    [0, 540].forEach(function (start) {
      ctx.strokeStyle = "#f5e3c8"; ctx.lineWidth = 5; ctx.beginPath();
      for (i = 0; i <= 24; i++) {
        x = start + i * 22.5; y = 8 + 86 * Math.sin(i / 24 * Math.PI);
        if (i === 0) { ctx.moveTo(x, y); } else { ctx.lineTo(x, y); }
      }
      ctx.stroke();
      for (i = 0; i < 8; i++) {
        x = start + 18 + i * 66; y = 12 + 82 * Math.sin((i + 0.5) / 8 * Math.PI);
        ctx.fillStyle = colours[i % 6];
        ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x + 48, y); ctx.lineTo(x + 24, y + 58); ctx.closePath(); ctx.fill();
      }
    });
    ctx.fillStyle = "rgba(10,5,16,.72)";
    ctx.strokeStyle = style.accent; ctx.lineWidth = 6;
    ctx.beginPath();
    if (ctx.roundRect) { ctx.roundRect(80, 185, 920, 615, 42); } else { ctx.rect(80, 185, 920, 615); }
    ctx.fill(); ctx.stroke();
    ctx.textAlign = "center";
    ctx.fillStyle = style.accent;
    ctx.font = "700 38px Rajdhani, Barlow, sans-serif";
    ctx.fillText(String(kicker).toUpperCase(), 540, 268);
    star(ctx, 540, 320, 32, style.accent);
    ctx.fillStyle = style.ink;
    /* Type steps down for long real names, sayings and
       venues rather than truncating them to make room for
       the brand plate. */
    var headingSize = 86, headingLines = [];
    while (headingSize >= 48) {
      ctx.font = "700 " + headingSize + "px Rajdhani, Barlow, sans-serif";
      headingLines = wrap(ctx, heading, 800);
      if (headingLines.length <= 3) { break; }
      headingSize -= 8;
    }
    headingLines = headingLines.slice(0, 3);
    y = 438;
    headingLines.forEach(function (line) {
      ctx.fillText(line, 540, y);
      y += Math.round(headingSize * 1.08);
    });
    y += 18;
    var bodySizes = [42, 38, 34, 30, 27], bodySize = 27, bodyLines = [];
    for (i = 0; i < bodySizes.length; i++) {
      bodySize = bodySizes[i];
      ctx.font = "600 " + bodySize + "px Barlow, sans-serif";
      bodyLines = [];
      lines.forEach(function (line) {
        bodyLines = bodyLines.concat(wrap(ctx, line, 790));
      });
      if (y + Math.max(0, bodyLines.length - 1) * Math.round(bodySize * 1.28) <= 778) { break; }
    }
    ctx.fillStyle = style.soft;
    bodyLines.forEach(function (part) {
      if (y <= 778) { ctx.fillText(part, 540, y); y += Math.round(bodySize * 1.28); }
    });
    ctx.fillStyle = "#fff7ea";
    ctx.strokeStyle = style.accent; ctx.lineWidth = 6;
    ctx.beginPath();
    if (ctx.roundRect) { ctx.roundRect(80, 822, 920, 205, 38); } else { ctx.rect(80, 822, 920, 205); }
    ctx.fill(); ctx.stroke();
    var fit = logoState === "ready" && logoImage
      ? logoFit(logoImage.naturalWidth, logoImage.naturalHeight, 360, 165) : null;
    var brandX = 540;
    if (fit) {
      ctx.drawImage(logoImage, 300 - fit.width / 2, 924 - fit.height / 2, fit.width, fit.height);
      brandX = 752;
    }
    ctx.fillStyle = "#2a1429";
    ctx.font = "700 " + (fit ? 42 : 50) + "px Rajdhani, Barlow, sans-serif";
    ctx.fillText("COSPLAY ALLSTARS", brandX, 900);
    ctx.fillStyle = "#8e2f4f";
    ctx.font = "700 " + (fit ? 38 : 44) + "px Rajdhani, Barlow, sans-serif";
    ctx.fillText(String(brand.website), brandX, 954);
    ctx.fillStyle = "#5c4356";
    ctx.font = "700 28px Rajdhani, Barlow, sans-serif";
    ctx.fillText(String(brand.motto).toUpperCase(), brandX, 1000);
    return canvas;
  }
  function cardCanvas(styleKey, kicker, heading, lines) {
    return drawCard(document.createElement("canvas"), styleKey, kicker, heading, lines);
  }

  function randomChallenge() {
    var box = panel(true), characters = data.characters || [];
    if (!characters.length) {
      box.appendChild(el("h2", "", "The wheel is resting"));
      box.appendChild(el("p", "", "There are no active characters in the catalogue just now, so there is nothing honest to spin for. Please check back later."));
      return;
    }
    var wrapNode = el("div", "ceam-ff-wheel-wrap");
    var wheel = el("div", "ceam-ff-wheel");
    wheel.setAttribute("aria-hidden", "true");
    wrapNode.appendChild(wheel);
    wrapNode.appendChild(el("span", "ceam-ff-wheel-pointer"));
    wrapNode.appendChild(el("span", "ceam-ff-wheel-hub", "COSPLAY ALLSTARS"));
    box.appendChild(wrapNode);
    var result = el("div", "");
    result.setAttribute("aria-live", "polite");
    var actions = el("div", "ceam-ff-actions");
    var status = statusLine(box);
    var turns = 0, current = null;
    var spin = button("Spin the wheel", "", function () {
      current = challenge(Math.random, characters);
      turns += 5 + Math.random();
      wheel.style.transform = "rotate(" + Math.round(turns * 360) + "deg)";
      spin.disabled = true;
      window.setTimeout(function () {
        spin.disabled = false;
        spin.textContent = "Spin again";
        result.textContent = "";
        var card = el("div", "ceam-ff-result");
        card.appendChild(el("p", "ceam-ff-category", "Your challenge"));
        card.appendChild(el("p", "ceam-ff-big", current.character));
        var facts = el("ul", "ceam-ff-facts");
        [[ "Franchise", current.franchise || "Cosplay Allstars catalogue" ],
         [ "Budget", current.budget ],
         [ "The twist", current.twist ]].forEach(function (fact) {
          var item = el("li");
          item.appendChild(el("strong", "", fact[0] + ": "));
          item.appendChild(document.createTextNode(fact[1]));
          facts.appendChild(item);
        });
        card.appendChild(facts);
        result.appendChild(card);
        share.textContent = "";
        share.appendChild(button("Copy challenge", "secondary", function () {
          copyText("My Cosplay Allstars challenge: " + current.character +
            (current.franchise ? " (" + current.franchise + ")" : "") +
            ". Budget: " + current.budget + ". The twist: " + current.twist + ".", status);
        }));
        share.appendChild(button("Download card", "secondary", function () {
          download(cardCanvas("plum", "Random Cosplay Challenge", current.character,
            [current.franchise, "Budget: " + current.budget, "The twist: " + current.twist].filter(Boolean)),
            "cosplay-allstars-challenge.png");
          status.textContent = "Your challenge card has downloaded.";
        }));
      }, reduced ? 0 : 2650);
    });
    actions.appendChild(spin);
    box.appendChild(actions);
    box.appendChild(result);
    var share = el("div", "ceam-ff-actions");
    box.appendChild(share);
  }

  function quiz() {
    var box = panel(false), answers = [];
    function show() {
      box.textContent = "";
      if (answers.length >= QUIZ.length) {
        var type = QUIZ_TYPES[quizResult(answers)];
        box.className = "ceam-ff-panel ceam-ff-centre";
        box.appendChild(el("p", "ceam-ff-category", "You are"));
        box.appendChild(el("p", "ceam-ff-big", type.name));
        box.appendChild(el("p", "", type.text));
        box.appendChild(el("p", "ceam-ff-note", "A character type, just for fun. Nobody is ranked and no real member is involved."));
        var status = statusLine(box);
        var actions = el("div", "ceam-ff-actions");
        actions.appendChild(button("Take it again", "", function () { answers = []; box.className = "ceam-ff-panel"; show(); }));
        actions.appendChild(button("Copy my result", "secondary", function () {
          copyText("Which Allstar Are You? I am " + type.name + ". " + type.text, status);
        }));
        actions.appendChild(button("Download card", "secondary", function () {
          download(cardCanvas("midnight", "Which Allstar Are You?", type.name, [type.text]), "cosplay-allstars-quiz.png");
        }));
        box.appendChild(actions);
        return;
      }
      var question = QUIZ[answers.length];
      box.appendChild(el("p", "ceam-ff-progress", "Question " + (answers.length + 1) + " of " + QUIZ.length));
      box.appendChild(el("h2", "", question.q));
      var list = el("div", "ceam-ff-answers");
      question.a.forEach(function (answer) {
        list.appendChild(button(answer[0], "", function () { answers.push(answer[1]); show(); }));
      });
      box.appendChild(list);
      if (answers.length) {
        var actions = el("div", "ceam-ff-actions");
        actions.appendChild(button("Back", "secondary", function () { answers.pop(); show(); }));
        box.appendChild(actions);
      }
    }
    show();
  }

  function bingo() {
    var box = panel(false), key = "ceam-for-fun-bingo-v1", saved = null;
    try { saved = JSON.parse(window.localStorage.getItem(key) || "null"); } catch (error) { saved = null; }
    var state = validBingo(saved) ? saved : { card: bingoCard(Math.random), taps: new Array(16).fill(false) };
    function save() {
      try { window.localStorage.setItem(key, JSON.stringify(state)); } catch (error) { /* A browser that refuses storage still plays for this visit. */ }
    }
    var printBrand = el("div", "ceam-ff-print-brand");
    if (brand.logo_url) {
      var printLogo = document.createElement("img");
      printLogo.src = brand.logo_url;
      printLogo.alt = "Cosplay Allstars logo";
      printLogo.onerror = function () { printLogo.remove(); };
      printBrand.appendChild(printLogo);
    }
    printBrand.appendChild(el("strong", "", "COSPLAY ALLSTARS"));
    printBrand.appendChild(el("span", "", brand.website));
    printBrand.appendChild(el("span", "", String(brand.motto).toUpperCase()));
    box.appendChild(printBrand);
    box.appendChild(el("h2", "", "Spot them, tap them"));
    box.appendChild(el("p", "", "A line across, down or corner to corner wins the moment. The full card wins the day, and probably a spotter's respect."));
    var status = statusLine(box);
    var grid = el("div", "ceam-ff-bingo");
    box.appendChild(grid);
    function announce() {
      var lines = bingoLines(state.taps);
      var taps = state.taps.filter(Boolean).length;
      status.textContent = taps === 16 ? "Full card. Parade complete, Allstar."
        : lines ? "Bingo. " + lines + (lines === 1 ? " line" : " lines") + " so far, " + taps + " of 16 spotted."
        : taps + " of 16 spotted.";
    }
    function draw() {
      grid.textContent = "";
      state.card.forEach(function (item, index) {
        var node = button(item, "", function () {
          state.taps[index] = !state.taps[index];
          node.setAttribute("aria-pressed", state.taps[index] ? "true" : "false");
          save(); announce();
        });
        node.setAttribute("aria-pressed", state.taps[index] ? "true" : "false");
        grid.appendChild(node);
      });
      announce();
    }
    var actions = el("div", "ceam-ff-actions");
    actions.appendChild(button("Print card", "secondary", function () { window.print(); }));
    actions.appendChild(button("New card", "secondary", function () {
      state = { card: bingoCard(Math.random), taps: new Array(16).fill(false) };
      save(); draw();
    }));
    actions.appendChild(button("Reset card", "secondary", function () {
      state.taps = new Array(16).fill(false);
      try { window.localStorage.removeItem(key); } catch (error) { /* Nothing stored to clear. */ }
      draw();
      status.textContent = "Card reset. Nothing is kept in this browser now.";
    }));
    box.appendChild(actions);
    save(); draw();
  }

  function memory() {
    var box = panel(false), characters = data.characters || [];
    if (characters.length < 4) {
      box.appendChild(el("h2", "", "Not enough cards yet"));
      box.appendChild(el("p", "", "The catalogue needs at least four active characters with pictures for a fair game, so the cards stay in the box for now rather than inventing anybody."));
      return;
    }
    box.appendChild(el("h2", "", "Match the pairs"));
    var status = statusLine(box);
    var grid = el("div", "ceam-ff-memory");
    box.appendChild(grid);
    var actions = el("div", "ceam-ff-actions");
    box.appendChild(actions);
    function start() {
      var deck = memoryDeck(Math.random, characters), open = [], matched = 0, moves = 0, locked = false;
      grid.textContent = "";
      status.textContent = "Turn two cards. " + (deck.length / 2) + " pairs to find.";
      deck.forEach(function (card) {
        var node = button("\u2605", "", function () {
          if (locked || node.disabled || open.indexOf(node) >= 0) { return; }
          node.textContent = "";
          var image = document.createElement("img");
          image.src = card.image_url;
          image.alt = card.name;
          node.appendChild(image);
          node.setAttribute("aria-label", card.name);
          node._card = card;
          open.push(node);
          if (open.length < 2) { return; }
          moves++;
          if (isMatch(open[0]._card, open[1]._card)) {
            open.forEach(function (found) { found.disabled = true; found.className = "matched"; });
            matched++;
            open = [];
            status.textContent = matched === deck.length / 2
              ? "Every pair found in " + moves + " moves. Create, inspire, unite."
              : "A pair. " + matched + " of " + (deck.length / 2) + " found, " + moves + " moves.";
            return;
          }
          locked = true;
          var pair = open; open = [];
          window.setTimeout(function () {
            pair.forEach(function (missed) {
              missed.textContent = "\u2605";
              missed.setAttribute("aria-label", "Face down card");
            });
            locked = false;
            status.textContent = moves + (moves === 1 ? " move." : " moves.");
          }, reduced ? 350 : 850);
        });
        node.setAttribute("aria-label", "Face down card");
        grid.appendChild(node);
      });
    }
    actions.appendChild(button("Shuffle and play again", "", start));
    start();
  }

  function reggieSays() {
    var box = panel(true), current = null;
    var category = el("p", "ceam-ff-category", "");
    var words = el("p", "ceam-ff-saying", "");
    words.setAttribute("aria-live", "polite");
    box.appendChild(category);
    box.appendChild(words);
    box.appendChild(el("p", "ceam-ff-note", "Sir Reginald Clawsworth III, Reggie the Raptor. Top hat, monocle and cravat, at your service."));
    var status = statusLine(box);
    function next() {
      current = saying(Math.random, current ? current.text : "");
      category.textContent = current.category;
      words.textContent = current.text;
      status.textContent = "";
    }
    var actions = el("div", "ceam-ff-actions");
    actions.appendChild(button("Reggie, another", "", next));
    actions.appendChild(button("Copy this wisdom", "secondary", function () {
      copyText("Reggie Says: " + current.text + " Sir Reginald Clawsworth III, Cosplay Allstars.", status);
    }));
    actions.appendChild(button("Download card", "secondary", function () {
      download(cardCanvas("plum", "Reggie Says - " + current.category, "Sir Reginald says", [current.text]), "reggie-says.png");
    }));
    box.appendChild(actions);
    next();
  }

  function nameGenerator() {
    var box = panel(true), current = null;
    var result = el("div", "");
    result.setAttribute("aria-live", "polite");
    box.appendChild(result);
    var status = statusLine(box);
    function next() {
      current = generatedName(Math.random);
      result.textContent = "";
      var card = el("div", "ceam-ff-result");
      card.appendChild(el("p", "ceam-ff-category", "Henceforth you shall be known as"));
      card.appendChild(el("p", "ceam-ff-big", current.name));
      var facts = el("ul", "ceam-ff-facts");
      [["Team", current.team], ["Catchphrase", current.catchphrase]].forEach(function (fact) {
        var item = el("li");
        item.appendChild(el("strong", "", fact[0] + ": "));
        item.appendChild(document.createTextNode(fact[1]));
        facts.appendChild(item);
      });
      card.appendChild(facts);
      result.appendChild(card);
      status.textContent = "";
    }
    var actions = el("div", "ceam-ff-actions");
    actions.appendChild(button("Generate another name", "", next));
    actions.appendChild(button("Copy my name", "secondary", function () {
      copyText("I am " + current.name + " of " + current.team + ". " + current.catchphrase, status);
    }));
    actions.appendChild(button("Download share card", "secondary", function () {
      download(cardCanvas("comic", "Cosplay Name Generator", current.name,
        ["of " + current.team, current.catchphrase]), "cosplay-allstars-name.png");
      status.textContent = "Your name card has downloaded.";
    }));
    box.appendChild(actions);
    next();
  }

  function countdownCards() {
    var box = panel(false), events = data.events || [];
    var chosenIndex = countdownChoice(events, data.default_index);
    if (chosenIndex < 0) {
      box.appendChild(el("h2", "", "No dated event to count to"));
      box.appendChild(el("p", "", "Cosplay Allstars has no public upcoming event with an exact date just now, so there is no countdown card rather than an invented one. Planned events, drafts and events that have finished are never offered here."));
      return;
    }
    box.appendChild(el("h2", "", "Choose an event"));
    box.appendChild(el("p", "", "Anyone can make a card for any dated Cosplay Allstars event. Pick the event and a style, then download a square picture made for socials, logo, website and all."));
    var label = el("label", "ceam-ff-select-label", "Event");
    label.htmlFor = "ceam-ff-event";
    box.appendChild(label);
    var select = el("select", "ceam-ff-select");
    select.id = "ceam-ff-event";
    events.forEach(function (event, index) {
      var option = el("option", "", event.title + " - " + event.date_label);
      option.value = String(index);
      select.appendChild(option);
    });
    select.value = String(chosenIndex);
    box.appendChild(select);
    var summary = el("p", "ceam-ff-event-summary", "");
    summary.setAttribute("aria-live", "polite");
    box.appendChild(summary);
    var styles = el("div", "ceam-ff-styles");
    var canvas = el("canvas", "ceam-ff-canvas");
    canvas.setAttribute("role", "img");
    var chosen = "seaside", current = null, result = null;
    function draw() {
      current = events[chosenIndex];
      result = eventCountdown(Date.now(), current);
      summary.textContent = current.title + ". " + current.date_label +
        (current.location ? ", " + current.location : "") + ". " + countdownLine(result) + ".";
      canvas.setAttribute("aria-label", current.title + ", " + current.date_label + ", " + countdownLine(result));
      drawCard(canvas, chosen, "Countdown", countdownLine(result),
        [current.title, current.date_label, current.location].filter(Boolean));
      Array.prototype.forEach.call(styles.children, function (node) {
        node.setAttribute("aria-pressed", node._style === chosen ? "true" : "false");
      });
    }
    select.addEventListener("change", function () {
      chosenIndex = countdownChoice(events, Number(select.value));
      draw();
    });
    Object.keys(STYLES).forEach(function (key) {
      var node = button(STYLES[key].label, "secondary", function () { chosen = key; draw(); });
      node._style = key;
      styles.appendChild(node);
    });
    box.appendChild(styles);
    box.appendChild(canvas);
    var status = statusLine(box);
    var actions = el("div", "ceam-ff-actions");
    actions.appendChild(button("Download countdown card", "", function () {
      download(canvas, cardFilename(current.title));
      status.textContent = "Your countdown card has downloaded.";
    }));
    actions.appendChild(button("Copy the words", "secondary", function () {
      copyText(countdownLine(result) + ". " + current.title + ", " + current.date_label +
        (current.location ? ", " + current.location : "") + ". Cosplay Allstars. " + brand.motto, status);
    }));
    box.appendChild(actions);
    box.appendChild(el("p", "ceam-ff-note", "Dated public upcoming events only, in date order, with Worthing Carnival chosen first where there is one. A planned event has no exact date, so it never gets a countdown, and drafts and finished events are not offered."));
    draw();
    whenLogoReady(draw);
  }

  var pages = {
    "random-cosplay-challenge": randomChallenge,
    "which-allstar-are-you": quiz,
    "carnival-bingo": bingo,
    "character-memory-game": memory,
    "reggie-says": reggieSays,
    "cosplay-name-generator": nameGenerator,
    "countdown-share-cards": countdownCards
  };
  if (pages[data.slug]) { pages[data.slug](); }
})();
