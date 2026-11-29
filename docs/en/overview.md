# Overview

## What YellowTDS Is

YellowTDS is a PHP traffic distribution and routing system. It decides which scenario should be applied to each request:

- Safe Flows
- offer funnel
- the Default flow of the **Traffic Back** system campaign

The system stores click, lead, payout, event, and campaign data in SQLite and exposes an admin panel for configuration and reporting.

## Main Entities

- campaign
- campaign domains
- Safe Flow settings
- flow settings
- flow
- step
- postback settings
- statistics settings
