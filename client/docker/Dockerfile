# syntax=docker/dockerfile:1@sha256:572cebbc2b15e6f84c077742952674889cb63cd5e9b80abdffcbe587b6f19183

FROM node:22-slim@sha256:be979e5523c76fa4d5ca4ebd3099078f220aa47ec39c48ad5b5df9314debd6eb AS base

RUN apt-get update && \
    apt-get install -y --no-install-recommends tzdata wget && \
    rm -rf /var/lib/apt/lists/*

WORKDIR /usr/src/app

COPY package*.json ./

RUN --mount=type=cache,target=/root/.npm \
    npm ci

COPY . .

RUN npm run build && npm prune --omit=dev

FROM base AS production

WORKDIR /usr/src/app

COPY --from=base --chown=node:node /usr/src/app ./
