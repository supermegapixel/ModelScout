#!/usr/bin/env python3
"""Build the local lab/provider SVG sprite from lobehub and simple-icons.

Usage:
  NODE_MODULES=/tmp/logo-src/node_modules python3 tools/build-logos.py
"""

from __future__ import annotations

import json
import os
import re
import subprocess
from pathlib import Path
from xml.sax.saxutils import escape

ROOT = Path(__file__).resolve().parents[1]
NODE = Path(os.environ.get("NODE_MODULES", "/tmp/logo-src/node_modules"))
LOBE = NODE / "@lobehub/icons-static-svg/icons"
SIMPLE = NODE / "simple-icons/icons"
OUT_DIR = ROOT / "assets/logos"
SVGO = NODE.parent / "node_modules/.bin/svgo"
if not SVGO.exists():
    SVGO = NODE / ".bin/svgo"

# symbol slug -> (package, filename). Color marks are preferred when they stay small.
ICONS: dict[str, tuple[str, str]] = {
    "openai": ("lobe", "openai.svg"),
    "anthropic": ("lobe", "anthropic.svg"),
    "claude": ("lobe", "claude-color.svg"),
    "qwen": ("lobe", "qwen-color.svg"),
    "alibaba": ("lobe", "alibaba-color.svg"),
    "fal": ("lobe", "fal-color.svg"),
    "mistral": ("lobe", "mistral-color.svg"),
    "meta": ("lobe", "meta.svg"),
    "google": ("lobe", "google-color.svg"),
    "gemini": ("lobe", "gemini-color.svg"),
    "bfl": ("lobe", "bfl.svg"),
    "flux": ("lobe", "flux.svg"),
    "zai": ("lobe", "zai.svg"),
    "zhipu": ("lobe", "zhipu-color.svg"),
    "deepseek": ("lobe", "deepseek-color.svg"),
    "aws": ("lobe", "aws-color.svg"),
    "bedrock": ("lobe", "bedrock-color.svg"),
    "xai": ("lobe", "xai.svg"),
    "nvidia": ("lobe", "nvidia-color.svg"),
    "replicate": ("lobe", "replicate.svg"),
    "fireworks": ("lobe", "fireworks-color.svg"),
    "kimi": ("lobe", "kimi-color.svg"),
    "moonshot": ("lobe", "moonshot.svg"),
    "stability": ("lobe", "stability-color.svg"),
    "cohere": ("lobe", "cohere-color.svg"),
    "ideogram": ("lobe", "ideogram.svg"),
    "minimax": ("lobe", "minimax-color.svg"),
    "recraft": ("lobe", "recraft.svg"),
    "together": ("lobe", "together-color.svg"),
    "voyage": ("lobe", "voyage-color.svg"),
    "novita": ("lobe", "novita-color.svg"),
    "azure": ("lobe", "azure-color.svg"),
    "vertex": ("lobe", "vertexai-color.svg"),
    "volcengine": ("lobe", "volcengine-color.svg"),
    "perplexity": ("lobe", "perplexity-color.svg"),
    "deepinfra": ("lobe", "deepinfra-color.svg"),
    "aihubmix": ("lobe", "aihubmix-color.svg"),
    "elevenlabs": ("lobe", "elevenlabs.svg"),
    "ai21": ("lobe", "ai21.svg"),
    "jina": ("lobe", "jina.svg"),
    "runway": ("lobe", "runway.svg"),
    "tencent": ("lobe", "tencent-color.svg"),
    "baseten": ("lobe", "baseten.svg"),
    "nebius": ("lobe", "nebius.svg"),
    "assemblyai": ("lobe", "assemblyai-color.svg"),
    "microsoft": ("lobe", "microsoft-color.svg"),
    "cloudflare": ("lobe", "cloudflare-color.svg"),
    "groq": ("lobe", "groq.svg"),
    "baidu": ("lobe", "baidu-color.svg"),
    "bytedance": ("lobe", "bytedance-color.svg"),
    "doubao": ("lobe", "doubao-color.svg"),
    "cerebras": ("lobe", "cerebras-color.svg"),
    "github": ("lobe", "github.svg"),
    "dbrx": ("lobe", "dbrx-color.svg"),
    "ibm": ("lobe", "ibm.svg"),
    "nous": ("lobe", "nousresearch.svg"),
    "openrouter": ("lobe", "openrouter-color.svg"),
    "snowflake": ("lobe", "snowflake-color.svg"),
    "inception": ("lobe", "inception.svg"),
    "liquid": ("lobe", "liquid.svg"),
    "sakana": ("lobe", "sakana-color.svg"),
    "upstage": ("lobe", "upstage-color.svg"),
    "stepfun": ("lobe", "stepfun-color.svg"),
    "vercel": ("lobe", "vercel.svg"),
    "lambda": ("lobe", "lambda.svg"),
    "featherless": ("lobe", "featherless-color.svg"),
    "anyscale": ("lobe", "anyscale-color.svg"),
    "huggingface": ("lobe", "huggingface-color.svg"),
    "wandb": ("lobe", "wandb-color.svg"),
    "kling": ("lobe", "kling-color.svg"),
    "luma": ("lobe", "luma-color.svg"),
    "midjourney": ("lobe", "midjourney.svg"),
    "aimlapi": ("lobe", "aimlapi.svg"),
    "gmi": ("lobe", "gmicloud.svg"),
    "chutes": ("lobe", "chutes.svg"),
    "kluster": ("lobe", "kluster-color.svg"),
    "hyperbolic": ("lobe", "hyperbolic-color.svg"),
    "parasail": ("lobe", "parasail.svg"),
    "friendli": ("lobe", "friendli.svg"),
    "crusoe": ("lobe", "crusoe-color.svg"),
    "inference": ("lobe", "inference.svg"),
    "morph": ("lobe", "morph-color.svg"),
    "relace": ("lobe", "relace.svg"),
    "perceptron": ("lobe", "perceptron.svg"),
    "reflection": ("lobe", "reflection-color.svg"),
    "reka": ("lobe", "reka.svg"),
    "internlm": ("lobe", "internlm-color.svg"),
    "baichuan": ("lobe", "baichuan-color.svg"),
    "hunyuan": ("lobe", "hunyuan-color.svg"),
    "huawei": ("lobe", "huawei-color.svg"),
    "yi": ("lobe", "yi-color.svg"),
    "skywork": ("lobe", "skywork-color.svg"),
    "fishaudio": ("lobe", "fishaudio.svg"),
    "xiaomimimo": ("lobe", "xiaomimimo.svg"),
    "workersai": ("lobe", "workersai-color.svg"),
    "streamlake": ("lobe", "streamlake-color.svg"),
    "siliconcloud": ("lobe", "siliconcloud-color.svg"),
    "sambanova": ("lobe", "sambanova-color.svg"),
    "hailuo": ("lobe", "hailuo-color.svg"),
    "sora": ("lobe", "sora-color.svg"),
    "deepgram": ("simple", "deepgram.svg"),
    "hostinger": ("simple", "hostinger.svg"),
    "xiaomi": ("simple", "xiaomi.svg"),
    "ovh": ("simple", "ovh.svg"),
    "scaleway": ("simple", "scaleway.svg"),
    "databricks": ("simple", "databricks.svg"),
    "modal": ("simple", "modal.svg"),
    "gradio": ("simple", "gradio.svg"),
    "empiriolabs": ("lobe", "empiriolabs-color.svg"),
    "opencode": ("lobe", "opencode.svg"),
    "aionlabs": ("lobe", "aionlabs-color.svg"),
}

# Normalized catalog name -> symbol slug, when the name does not match the slug.
ALIASES = {
    "alibabaqwen": "qwen",
    "alibaba": "alibaba",
    "qwen": "qwen",
    "blackforestlabs": "bfl",
    "flux": "flux",
    "zai": "zai",
    "zhipu": "zhipu",
    "zhipuai": "zhipu",
    "amazon": "aws",
    "amazonaws": "aws",
    "amazonnova": "aws",
    "awsbedrock": "bedrock",
    "bedrock": "bedrock",
    "nvidianim": "nvidia",
    "moonshotai": "kimi",
    "moonshot": "moonshot",
    "kimi": "kimi",
    "stabilityai": "stability",
    "voyageai": "voyage",
    "azureai": "azure",
    "azuretext": "azure",
    "vertexai": "vertex",
    "vertexaitextmodels": "vertex",
    "vertexaiembeddingmodels": "vertex",
    "vertexaiai21models": "vertex",
    "vertexaideepseekmodels": "vertex",
    "vertexaiminimaxmodels": "vertex",
    "vertexaimoonshotmodels": "vertex",
    "vertexaiopenaimodels": "vertex",
    "vertexaiqwenmodels": "vertex",
    "vertexaizaimodels": "vertex",
    "jinaai": "jina",
    "jinai": "jina",
    "runwayml": "runway",
    "bytedanceseed": "bytedance",
    "bytedance": "bytedance",
    "ibmgranite": "ibm",
    "nousresearch": "nous",
    "liquidai": "liquid",
    "aimlapi": "aimlapi",
    "aiml": "aimlapi",
    "gmi": "gmi",
    "gmicloud": "gmi",
    "inferencenet": "inference",
    "rekaai": "reka",
    "huaweimaas": "huawei",
    "xiaomimimo": "xiaomimimo",
    "workersai": "workersai",
    "siliconcloud": "siliconcloud",
    "ovhcloud": "ovh",
    "perplexityorchestrator": "perplexity",
    "fireworksaiembeddingmodels": "fireworks",
    "chatgpt": "openai",
    "textcompletionopenai": "openai",
    "textcompletioncodestral": "mistral",
    "codestral": "mistral",
    "metallama": "meta",
    "llama": "meta",
    "githubcopilot": "github",
    "weightsbiases": "wandb",
    "weightsandbiases": "wandb",
    "sambanova": "sambanova",
    "deepgram": "deepgram",
    "hostinger": "hostinger",
    "elevenlabs": "elevenlabs",
    "assemblyai": "assemblyai",
    "openrouter": "openrouter",
    "cloudflare": "cloudflare",
    "databricks": "databricks",
    "dbrx": "dbrx",
    "stepfun": "stepfun",
    "upstage": "upstage",
    "sakana": "sakana",
    "inception": "inception",
    "textcompletioninception": "inception",
    "featherless": "featherless",
    "anyscale": "anyscale",
    "huggingface": "huggingface",
    "cerebras": "cerebras",
    "baidu": "baidu",
    "tencent": "tencent",
    "hunyuan": "hunyuan",
    "microsoft": "microsoft",
    "google": "google",
    "gemini": "gemini",
    "meta": "meta",
    "openai": "openai",
    "anthropic": "anthropic",
    "claude": "claude",
    "mistral": "mistral",
    "deepseek": "deepseek",
    "xai": "xai",
    "grok": "xai",
    "nvidia": "nvidia",
    "cohere": "cohere",
    "ai21": "ai21",
    "minimax": "minimax",
    "ideogram": "ideogram",
    "recraft": "recraft",
    "together": "together",
    "groq": "groq",
    "replicate": "replicate",
    "fal": "fal",
    "vercel": "vercel",
    "github": "github",
    "azure": "azure",
    "lambda": "lambda",
    "nebius": "nebius",
    "novita": "novita",
    "baseten": "baseten",
    "volcengine": "volcengine",
    "snowflake": "snowflake",
    "ibm": "ibm",
    "xiaomi": "xiaomi",
    "scaleway": "scaleway",
    "doubao": "doubao",
    "kling": "kling",
    "luma": "luma",
    "midjourney": "midjourney",
    "hailuo": "hailuo",
    "sora": "sora",
    "baichuan": "baichuan",
    "internlm": "internlm",
    "yi": "yi",
    "skywork": "skywork",
    "fishaudio": "fishaudio",
    "chutes": "chutes",
    "kluster": "kluster",
    "hyperbolic": "hyperbolic",
    "parasail": "parasail",
    "friendli": "friendli",
    "crusoe": "crusoe",
    "morph": "morph",
    "relace": "relace",
    "perceptron": "perceptron",
    "reflection": "reflection",
    "reka": "reka",
    "inference": "inference",
    "aihubmix": "aihubmix",
    "deepinfra": "deepinfra",
    "streamlake": "streamlake",
    "siliconcloud": "siliconcloud",
    "gradio": "gradio",
    "modal": "modal",
    "ovh": "ovh",
    "empiriolabs": "empiriolabs",
    "opencodego": "opencode",
    "opencode": "opencode",
    "aionlabs": "aionlabs",
}


def norm(name: str) -> str:
    return re.sub(r"[^a-z0-9]+", "", name.lower())


def source_path(spec: tuple[str, str]) -> Path:
    package, filename = spec
    base = LOBE if package == "lobe" else SIMPLE
    return base / filename


def optimize(src: Path, dest: Path) -> None:
    dest.parent.mkdir(parents=True, exist_ok=True)
    cmd = [str(SVGO), "-i", str(src), "-o", str(dest)]
    subprocess.run(cmd, check=True, capture_output=True)


def namespace_ids(inner: str, prefix: str) -> str:
    ids = re.findall(r'\bid="([^"]+)"', inner)
    for ident in sorted(set(ids), key=len, reverse=True):
        inner = inner.replace(f'id="{ident}"', f'id="{prefix}{ident}"')
        inner = inner.replace(f"url(#{ident})", f"url(#{prefix}{ident})")
        inner = inner.replace(f'href="#{ident}"', f'href="#{prefix}{ident}"')
        inner = inner.replace(f"href='#{ident}'", f"href='#{prefix}{ident}'")
    return inner


def to_symbol(svg: str, symbol_id: str) -> str:
    view = re.search(r'viewBox="([^"]+)"', svg)
    view_box = view.group(1) if view else "0 0 24 24"
    inner = re.sub(r"^.*?<svg\b[^>]*>", "", svg, count=1, flags=re.S)
    inner = re.sub(r"</svg>\s*$", "", inner)
    inner = re.sub(r"<title>.*?</title>", "", inner, flags=re.S)
    inner = re.sub(r"<desc>.*?</desc>", "", inner, flags=re.S)
    inner = re.sub(r"""\sstyle=(['"]).*?\1""", "", inner)
    inner = namespace_ids(inner, symbol_id + "-")
    inner = inner.strip()
    return f'<symbol id="{escape(symbol_id)}" viewBox="{escape(view_box)}">{inner}</symbol>'


def main() -> None:
    if not LOBE.is_dir() or not SIMPLE.is_dir():
        raise SystemExit(f"Icon packages not found under {NODE}")
    catalog = json.loads((ROOT / "data/catalog.json").read_text(encoding="utf-8"))
    names: list[tuple[str, str, int]] = []
    for lab in catalog.get("labs", []):
        names.append((lab["name"], "lab", int(lab.get("count", 0))))
    for provider in catalog.get("providers", []):
        names.append((provider, "provider", 0))

    chosen: dict[str, tuple[str, str]] = {}
    mapping: dict[str, str] = {}
    missing: list[tuple[int, str, str]] = []

    def assign(name: str, kind: str, count: int) -> None:
        key = norm(name)
        if not key:
            return
        slug = ALIASES.get(key)
        if slug is None and key in ICONS:
            slug = key
        if slug is None or slug not in ICONS:
            if kind == "lab" and count >= 8:
                missing.append((count, kind, name))
            elif kind == "provider" and key not in mapping:
                missing.append((0, kind, name))
            return
        chosen[slug] = ICONS[slug]
        mapping[key] = f"smp-logo-{slug}"

    for name, kind, count in names:
        assign(name, kind, count)
    for key, slug in ALIASES.items():
        if slug in ICONS:
            chosen[slug] = ICONS[slug]
            mapping[key] = f"smp-logo-{slug}"

    tmp = Path("/tmp/smp-logo-opt")
    tmp.mkdir(parents=True, exist_ok=True)
    symbols: list[str] = []
    kept: list[str] = []
    skipped: list[str] = []
    for slug, spec in sorted(chosen.items()):
        src = source_path(spec)
        if not src.exists():
            skipped.append(f"{slug} missing {src.name}")
            continue
        dest = tmp / f"{slug}.svg"
        optimize(src, dest)
        raw = dest.read_text(encoding="utf-8")
        if len(raw) > 12000:
            skipped.append(f"{slug} too large ({len(raw)} bytes)")
            continue
        symbols.append(to_symbol(raw, f"smp-logo-{slug}"))
        kept.append(slug)

    kept_ids = {f"smp-logo-{slug}" for slug in kept}
    mapping = {key: value for key, value in mapping.items() if value in kept_ids}
    sprite = (
        '<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">'
        + "".join(symbols)
        + "</svg>\n"
    )
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    (OUT_DIR / "sprite.svg").write_text(sprite, encoding="utf-8")
    (OUT_DIR / "map.json").write_text(
        json.dumps(dict(sorted(mapping.items())), separators=(",", ":")) + "\n",
        encoding="utf-8",
    )

    labs = catalog["labs"]
    providers = catalog["providers"]
    models = catalog["models"]
    lab_hit = [lab for lab in labs if norm(lab["name"]) in mapping]
    provider_hit = [name for name in providers if norm(name) in mapping]
    model_lab = 0
    model_any = 0
    for model in models:
        lab_ok = norm(model.get("lab", "")) in mapping
        prov_ok = any(norm(name) in mapping for name in model.get("providers", []))
        if lab_ok:
            model_lab += 1
        if lab_ok or prov_ok:
            model_any += 1
    total_models = len(models) or 1
    raw = (OUT_DIR / "sprite.svg").stat().st_size
    import gzip

    gz = len(gzip.compress((OUT_DIR / "sprite.svg").read_bytes(), mtime=0))
    print(f"symbols {len(kept)}")
    print(f"map keys {len(mapping)}")
    print(f"sprite raw {raw} gzip {gz}")
    print(f"labs {len(lab_hit)}/{len(labs)} ({100*len(lab_hit)/len(labs):.1f}%)")
    print(f"providers {len(provider_hit)}/{len(providers)} ({100*len(provider_hit)/len(providers):.1f}%)")
    print(f"models by lab {model_lab}/{total_models} ({100*model_lab/total_models:.1f}%)")
    print(f"models by lab or provider {model_any}/{total_models} ({100*model_any/total_models:.1f}%)")
    print("covered labs:", ", ".join(sorted(lab["name"] for lab in lab_hit)))
    print("skipped:", "; ".join(skipped) or "none")
    notable = [f"{count} {name}" for count, kind, name in sorted(missing, reverse=True) if kind == "lab"]
    print("unmatched labs with 8+ models:", "; ".join(notable) or "none")


if __name__ == "__main__":
    main()
