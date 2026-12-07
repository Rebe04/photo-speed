# PhotoSpeed

**A marketplace for photos of local sports events in Colombia.**
Organizers create events, photographers upload their photos, and athletes find their own photos by bib number or by selfie, then buy them one by one or as a package.

🔗 Live: [photospeed.com.co](https://photospeed.com.co)

---

## Why I built it

In Colombia, local races and rides are usually covered by big platforms with exclusive deals and high fees, so local photographers keep very little of each sale. PhotoSpeed takes a different approach:

- **Better earnings for photographers:** a low, transparent platform fee.
- **Open events:** the organizer decides how many photographers can join and on what terms, not an exclusive deal with the platform.

I'm also an event photographer, so I built it around problems I have myself.

## What it does

| Role             | What they can do                                                                                                                |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| **Athlete**      | Search photos by bib number or selfie, buy single photos or a package, and download them. Buying only needs an email address. |
| **Photographer** | Apply to events, upload photos straight from the browser, and track sales and balance.                                         |
| **Organizer**    | Create events, set prices and rules (presale, package minimum, coupons, sponsored events), and approve photographers.          |
| **Admin**        | Verify photographers and organizers, review bibs the OCR missed, handle refunds, and run payouts.                              |

**Highlights**

- **Bib detection:** OCR with AWS Rekognition (DetectText) reads the bib numbers in every photo, and a review screen covers the ones it misses.
- **Face search:** one face collection per event. Athletes find their photos with a selfie. The selfie is processed in memory and never stored, with explicit consent and a "delete my data" option.
- **Payments with Wompi:** checkout, signed webhooks, and gateway fees split per order item.
- **Payouts:** a ledger tracks what each photographer and organizer is owed. Payouts run twice a month, with a PDF statement emailed to each person.
- **Direct uploads:** photos go from the browser to object storage with presigned URLs. Originals stay private and are only served through temporary signed URLs to the buyer.
- **Sensitive data:** bank details are encrypted and shown masked, and changing them asks for the password again.

## Stack

- **Backend:** Laravel 13, PHP 8.3, PostgreSQL, Redis + Horizon for queues
- **Frontend:** Inertia.js, React 19, TypeScript, Tailwind CSS 4, shadcn/ui
- **Services:** AWS Rekognition, DigitalOcean Spaces (S3), Wompi
- **Quality:** Pest, Larastan (PHPStan), Laravel Pint, GitHub Actions
- **Deploy:** Laravel Forge on DigitalOcean

## How it's built

- **Spec first.** [`docs/ESPECIFICACION.md`](docs/ESPECIFICACION.md) is a living spec with the business rules, the data model and the open decisions. If something isn't in the spec, it gets decided there before it's built.
- **Small PRs.** Every feature goes through its own branch and pull request (90+ so far), and CI runs the full test suite against PostgreSQL and Redis on each one.
- **1,200+ tests** in Pest, covering business rules like pricing, coupons, payouts and permissions.
- **Thin controllers.** Business logic lives in Action classes (one per use case), with Form Requests for validation, Policies for authorization, and PHP Enums for states.
- **Heavy work runs in the background.** Image processing and every call to AI services run in queued jobs, never in the request.

## Built with Claude Code

I build PhotoSpeed with Claude Code, and the repo is set up for that:

- [`CLAUDE.md`](CLAUDE.md) holds the stack, conventions and rules the AI must follow, like "money is always an integer in COP" and "never process images in the request".
- Each task is small and goes through a branch and a PR. I review the diff, run it locally and check permissions before merging, and CI has to pass.
- The spec is the source of truth for both me and the AI. That keeps generated code tied to real business rules instead of guesses.

## Running it locally

Requirements: PHP 8.3+, Composer, Node.js, PostgreSQL and Redis (or Docker with the included `docker-compose.yml`).

```bash
git clone https://github.com/Rebe04/photo-speed.git
cd photo-speed
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev
```

Run the tests:

```bash
php artisan test
```

---

Built by [Raúl Esteban Benítez](https://www.linkedin.com/in/estebanbenitez) · Full stack developer from Colombia.
