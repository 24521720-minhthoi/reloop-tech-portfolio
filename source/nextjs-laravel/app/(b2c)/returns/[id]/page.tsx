"use client";
import { useParams } from "next/navigation";
import { ReturnDetail } from "@/components/return-detail";
export default function ReturnPage(){const {id}=useParams<{id:string}>();return <ReturnDetail id={id} />;}
