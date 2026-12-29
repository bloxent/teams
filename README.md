# Teams

Who may do what on which servers, as one map. People stand on one side, groups of servers on the other. Draw a line, and everybody in the team has the
rights on every server of the group. Pull it off, and they are gone.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

## What you get

- **The map.** Pull a line from a team to a group and choose what it gives. Pull its end off to take it away. The same with buttons and the keyboard, and as a
  list on a phone.
- **It follows by itself.** Somebody new in the team has the rights at once. So has the team on a new server in the group. Whoever leaves loses them, also in
  an open console and over SFTP.
- **Groups.** Servers you choose one by one, or all of yours including those that come later. A category from Roost becomes a group with one press.
- **Teams, or one person.** For good or until a day. Somebody can lead a team: they take people in and out, and change nothing else.
- **Rights in four steps.** Look, run, build, everything. Or each right by itself, also those of other extensions.
- **Guest keys.** A link with a QR code for one server or a group, with a time that runs down and a number of people. You can end it at any moment, take one
  guest out, or give more time.
- **The page Users stays yours.** What was given there by hand is never overwritten or taken away. What you take away there stays away, and the map tells you.
- **A record.** Who gave what to whom, and when.
- **For administrators.** All maps, one person across all servers, stop a map and let it go on, and the rules for keys.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

The people and servers in the pictures are made up.

### Draw a line to give

People on one side, groups of servers on the other. The word on a line says how much it gives.

![The map: teams on the left, groups of servers on the right, lines with rights between them](art/page.webp)

### Choose how much

Four steps, or each right by itself.

![Dialog of a line with four steps and the single rights below](art/line.webp)

### Teams with people who come and go

For good or until a day. Somebody can lead a team without being able to change its rights.

![Dialog of a team with its people, one who leads it and one until a day](art/team.webp)

### Groups of servers

Choose them one by one, or take all of yours with those that come later.

![Dialog of a group with the servers in it](art/group.webp)

### Let a guest in for a few hours

Each key shows how long it still opens and how many have used it.

![Three guest keys with the time that is left](art/keys.webp)

![Dialog for a new guest key](art/key-new.webp)

### What the guest sees

What they get, from whom and how long, before they enter.

![Dialog with the servers, the rights and the time left of a guest key](art/redeem.webp)

### What others gave you

![List of teams and servers that somebody else opened for you](art/mine.webp)

### Who gave what

![The record, newest first](art/record.webp)

### The rules for the whole panel

![Settings for administrators: who may start a map, guest keys, and what happens on removal](art/admin.webp)

### Arabic, and the phone

![The map in Arabic, from right to left](art/arabic.webp)

<img src="art/phone.webp" width="300" alt="The map as a list on a phone">

## Install

In the panel: take the `.pteroext` file from the newest release, open Admin, Extensions, press Install, choose it and tick "Enable after install".

Or with [blx](https://github.com/bloxent/bloxent):

    blx install teams

You need Pterodactyl v2. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Then open Teams in your account: make a group, make a team, draw a line.

The panel takes the word in its menu from the package, so that one stays English unless the extension
[Languages](https://github.com/bloxent/languages) is installed.

## When it is switched off or removed

| | What lasts | What has an end | What was given by hand |
|---|---|---|---|
| Switched off | stays, and nobody keeps it up to date | is taken back, and comes again when Teams is switched on in time | stays |
| Removed, "Take them back" | is taken back | is taken back | stays |
| Removed, "Leave them" | stays as ordinary entries on the page Users | is taken back | stays |

To take it away: `blx remove teams`, or Remove on the page Extensions. You choose between the last two under Admin, Teams, Settings, before you remove it.
"Take them back" is what counts if you choose nothing. Maps, keys and the record are deleted when it is removed.

## With our other extensions

Teams works alone. If one of these is there, it uses it:

| Extension | What it adds |
|---|---|
| Roost | your categories of servers can become groups |
| Plans | for which servers it is open, how many people come in through it and how many keys are open |
| Hooks | a key was made, used, ended or is over |
| Planner | the end of a key stands in the calendar |
| Zrzur Bot | messages arrive in Zrzur; without it by e-mail |

## What is safe about it

- Teams has no rights of its own beside the panel. It writes the panel's own entries through the panel's own actions, so the panel and the node (Wings) enforce
  everything as always.
- Nobody gives a right they do not have. You can give on your own servers, and on servers where you have all three rights over users by hand. What
  you have from a team or a key you cannot pass on.
- That is worked out anew each time. When a server gets another owner, what the old one gave there is taken back, and their keys for it end.
- A key has 256 random bits. The panel keeps only its hash, so nobody can read it there, and it is shown once. In the link it stands behind the "#", which
  browsers do not send, so it is in no log of a web server.
- Whoever tries keys is stopped after twelve in a minute. Before the sign-in a key says only its name, who gave it and until when.
- A guest never gets rights over users.
- An API key may look at the map and changes nothing on it.
- When a key is over or a line is pulled off, the next request already gets nothing, without waiting for the queue or the scheduler. An open console is closed when the scheduler comes by, within the
  minute.
- An account for a guest who has none is made only if you switch that on.

## Limits

- The line "Bloxent by Zrzur" has to stay. Where it is removed, the extension stops until it is back; the panel goes on. While it is stopped, nobody looks at
  the clock: what has an end stays until the line is back.
- The same is true if somebody takes the files away or changes the database instead of using the page Extensions.
- What a guest did or saw outlives the key: files, schedules, a password they read. Give only what is needed.
- If the scheduler does not run and nobody uses the panel, an open console lives until its own token ends, ten minutes at most.
- If a node cannot be reached, the rights are gone in the panel at once, and the panel tries three times to tell the node.

## What was not tried

Everything above was tried on a real panel with MariaDB and a real node. Not tried: a panel with two nodes, a real mail provider, Safari, Firefox and a real
phone. On a panel with 300 servers and 200 people a line for 6000 entries is drawn at once, and the queue then works for some minutes until all have it. What is
taken away opens nothing any more in that time; a console that is open closes when the queue comes to it.

## Outside calls

None. No tracking.
